<?php

namespace NextDeveloper\CRM\Services;


use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\Projects;
use NextDeveloper\Flow\Database\Models\Pipelines;
use NextDeveloper\Flow\Services\PipelinesService;
use NextDeveloper\CRM\Services\AbstractServices\AbstractProjectsService;
use NextDeveloper\CRM\Services\Clients\ProjectClientService;


/**
 * This class is responsible from managing the data for Projects
 *
 * Class ProjectsService.
 *
 * @package NextDeveloper\CRM\Database\Models
 */
class ProjectsService extends AbstractProjectsService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    public static function create(array $data)
    {
        $data = self::dropNullStatus($data);
        self::assertProjectUrl($data);
        // url is optional: a missing/blank url is stored as NULL (crm_projects.url is nullable)
        $data['url'] = filled($data['url'] ?? null) ? $data['url'] : null;
        $data = \NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data);

        // Every project is its own flow pipeline. The pipeline is created first (it needs no project row)
        // and the project row stores its id; a client can not hand in a pipeline of its own.
        $templateId = $data['flow_template_id'] ?? null;
        unset($data['flow_template_id'], $data['flow_pipeline_id']);

        // One transaction around pipeline + project + back-link: a failure at any step rolls all three back, so
        // there is never a project without its pipeline, an orphan pipeline or a half-linked pair. The
        // transaction inside createFromTemplate() becomes a savepoint of this one (same connection).
        return DB::transaction(function () use ($data, $templateId) {
            $pipeline = self::provisionFlow($templateId, $data['name'] ?? null);
            $data['flow_pipeline_id'] = $pipeline->id;

            $project = parent::create(self::prepareTokenForCreate($data));

            self::linkFlowPipelineToProject($project);

            return $project;
        });
    }

    /**
     * Creates the project's pipeline from a template (default config crm.project_flow_template:
     * To do / In progress / Review / Done, Done is won).
     *
     * @throws NotAllowedException when the template is unknown or is not a project template
     */
    public static function provisionFlow(?string $templateId, ?string $name): Pipelines
    {
        $templateId = $templateId ?: config('crm.project_flow_template', 'blank-project');
        $template = config("flow.pipeline_templates.{$templateId}");

        if (!$template || ($template['kind'] ?? null) !== PipelinesService::KIND_PROJECT) {
            throw new NotAllowedException("Pipeline template '{$templateId}' is not a project template.");
        }

        return PipelinesService::createFromTemplate($templateId, $name, PipelinesService::KIND_PROJECT);
    }

    /**
     * The pipeline is created before the project row exists, so its object_id could not be set then.
     * Point the pipeline's object_type / object_id back at the project (same as campaigns).
     */
    public static function linkFlowPipelineToProject(Projects $project): void
    {
        if (!$project->flow_pipeline_id) {
            return;
        }

        $pipeline = Pipelines::withoutGlobalScopes()->where('id', $project->flow_pipeline_id)->first();

        if (!$pipeline) {
            return;
        }

        PipelinesService::update($pipeline->uuid, [
            'object_type' => str_replace('\\Database\\Models', '', get_class($project)),
            'object_id'   => $project->id,
        ]);
    }

    public static function update($id, array $data)
    {
        $data = self::dropNullStatus($data);
        self::assertProjectUrl($data);
        $data = \NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data);

        // The pipeline is set once at creation; a client never re-points it.
        unset($data['flow_pipeline_id'], $data['flow_template_id']);

        $project = parent::update($id, self::prepareTokenForUpdate($data));

        // Renaming the project renames its pipeline.
        if (array_key_exists('name', $data) && $project?->flow_pipeline_id) {
            $pipeline = Pipelines::withoutGlobalScopes()->where('id', $project->flow_pipeline_id)->first();

            if ($pipeline && $pipeline->name !== $project->name) {
                PipelinesService::update($pipeline->uuid, ['name' => $project->name]);
            }
        }

        return $project;
    }

    /**
     * Deleting a project deletes (soft) its pipeline. The tasks themselves are kept.
     */
    public static function delete($id)
    {
        $project = Projects::where('uuid', $id)->first();

        $result = parent::delete($id);

        if ($project?->flow_pipeline_id) {
            $pipeline = Pipelines::withoutGlobalScopes()->where('id', $project->flow_pipeline_id)->first();

            if ($pipeline) {
                PipelinesService::delete($pipeline->uuid);
            }
        }

        return $result;
    }

    /**
     * crm_projects.status is NOT NULL with a default: an empty value keeps the current (or default) column.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function dropNullStatus(array $data): array
    {
        if (array_key_exists('status', $data) && blank($data['status'])) {
            unset($data['status']);
        }

        return $data;
    }

    /**
     * SSRF guard on write: a supplied url must be a public http(s) address (github/gitlab hosts are always public).
     */
    private static function assertProjectUrl(array $data): void
    {
        if (!empty($data['url']) && is_string($data['url'])) {
            ProjectClientService::assertPublicUrl($data['url']);
        }
    }

    /**
     * A blank token is not a token: store nothing instead of an encrypted empty string.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareTokenForCreate(array $data): array
    {
        unset($data['remove_token']);

        if (array_key_exists('token', $data) && blank($data['token'])) {
            unset($data['token']);
        }

        return $data;
    }

    /**
     * The token is write-only, so clients can't send it back. A missing or blank token keeps
     * the stored one; `remove_token: true` clears it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareTokenForUpdate(array $data): array
    {
        $removeToken = filter_var($data['remove_token'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($data['remove_token']);

        if ($removeToken) {
            $data['token'] = null;

            return $data;
        }

        if (!array_key_exists('token', $data) || blank($data['token'])) {
            unset($data['token']);
        }

        return $data;
    }

    /**
     * @throws GuzzleException
     */
    public static function getByRef($ref): ?Projects
    {
        $model = parent::getByRef($ref);

        if ($model) {
            try {
                $projectClientService = new ProjectClientService($model);
                $issues = $projectClientService->getProjectIssues();
                $readme = $projectClientService->getProjectReadme();

                $model->readme = $readme;
                $model->issues = $issues;
            } catch (\Exception $e) {

                Log::error("CRM::ProjectsService@getByRef: " . $e->getMessage());

                $model->issues = [];
            }
        }

        return $model;
    }
}
