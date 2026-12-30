<?php

namespace NextDeveloper\CRM\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use NextDeveloper\CRM\Database\Models\Importers;
use NextDeveloper\CRM\Jobs\Importers\ImportLeadJob;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Public "lead intake" API: a website form or partner system posts a customer's information with a per-importer
 * secret token. The request is checked synchronously (token, payload, importer pipeline/stage) so the caller learns
 * about errors immediately, then the actual work (IAM user + account, CRM account, opportunity, flow item in the
 * importer's pipeline/stage) is queued through ImportLeadJob -> LeadImporterService.
 *
 * The endpoint uses a crm_importers row with source_type 'api' or 'ideasoft' (the Ideasoft website form). Its config follows LeadImporterService (flow_pipeline_id,
 * flow_stage_id / flow_stage_name, opportunity_type, tags, default_country_code, forms...). The token is shown once by
 * issueToken(); only its sha256 is stored in config.intake_token_hash.
 *
 * The sender may use its own JSON shape. config.field_map maps a target of self::TARGETS to a dot path in that JSON
 * (e.g. {"email": "contact.mail", "opportunity.income": "deal.amount"}); "name" may be a list of paths, joined with a
 * space. A target without a mapping (or whose path is absent) is read under its own name, e.g. {"opportunity":
 * {"income": 500}}. Everything that is not consumed by a target is kept in "fields" and shown on the opportunity.
 */
class LeadIntakeService
{
    public const SOURCE_TYPE = 'api';

    // The Ideasoft website form posts here too; its importer keeps source_type 'ideasoft' so the opportunities are
    // sourced (and deduplicated, tagged and routed to a pipeline) as Ideasoft leads, apart from generic api ones.
    public const SOURCE_TYPE_IDEASOFT = 'ideasoft';

    public const SOURCE_TYPES = [self::SOURCE_TYPE, self::SOURCE_TYPE_IDEASOFT];

    // Everything a sender may set, with its validation rule. This is a whitelist: ids, ownership, source and status or
    // verification flags are deliberately absent.
    public const TARGETS = [
        'name'        => 'nullable|string|max:255',
        'email'       => 'nullable|email|max:255',
        'phone'       => 'nullable|string|max:32',
        'form'        => 'nullable|string|max:100',
        'description' => 'nullable|string|max:5000',
        'external_id' => 'nullable|string|max:255',

        'user.name'     => 'nullable|string|max:255',
        'user.surname'  => 'nullable|string|max:255',
        'user.about'    => 'nullable|string|max:2000',
        'user.pronoun'  => 'nullable|string|max:50',
        'user.birthday' => 'nullable|date',
        'user.country'  => 'nullable|string|max:3',
        'user.language' => 'nullable|string|max:5',
        'user.tags'     => 'nullable|array|max:20',

        'account.name'         => 'nullable|string|max:255',
        'account.description'  => 'nullable|string|max:2000',
        'account.phone_number' => 'nullable|string|max:32',
        'account.country'      => 'nullable|string|max:3',
        'account.tags'         => 'nullable|array|max:20',

        'crm_account.position'               => 'nullable|string|max:255',
        'crm_account.additional_information' => 'nullable|string|max:5000',
        'crm_account.city'                   => 'nullable|string|max:255',
        'crm_account.office_email'           => 'nullable|email|max:255',
        'crm_account.office_phone_number'    => 'nullable|string|max:32',
        'crm_account.office_phone_extension' => 'nullable|string|max:16',
        'crm_account.tags'                   => 'nullable|array|max:20',

        'opportunity.name'        => 'nullable|string|max:255',
        'opportunity.income'      => 'nullable|numeric|min:0',
        'opportunity.currency'    => 'nullable|string|max:3',
        'opportunity.probability' => 'nullable|integer|min:0|max:100',
        'opportunity.deadline'    => 'nullable|date',
        // Open stages only: won / lost come from the pipeline stage the card is in
        'opportunity.opportunity_stage' => 'nullable|string|in:lead,prospect,qualification,need-analysis,value-proposition,identifying-decision-makers,proposal,negotiation,perception-analysis,renewal',
        'opportunity.type'        => 'nullable|string|max:50',
        'opportunity.tags'        => 'nullable|array|max:20',
    ];

    private const MAX_EXTRA_BYTES = 65536;

    /**
     * Resolves the importer and verifies the token. Both failures return null so a caller cannot tell an unknown
     * importer from a wrong token.
     */
    public static function authenticate(string $importerUuid, ?string $token): ?Importers
    {
        $importer = Str::isUuid($importerUuid)
            ? Importers::withoutGlobalScopes()->where('uuid', $importerUuid)->whereIn('source_type', self::SOURCE_TYPES)->first()
            : null;

        $hash = $importer->config['intake_token_hash'] ?? null;

        if (!$importer || !$hash || !$token || !hash_equals($hash, hash('sha256', $token))) {
            return null;
        }

        return $importer;
    }

    /**
     * Validates, pre-checks and queues one lead.
     *
     * @return array{status: string, importer_id: string}
     * @throws \Illuminate\Validation\ValidationException for a bad payload
     * @throws \InvalidArgumentException when the importer cannot take the lead (inactive, no pipeline/stage...)
     */
    public static function submit(Importers $importer, array $payload): array
    {
        if ($importer->status !== 'active') {
            throw new \InvalidArgumentException('Importer is not active.');
        }

        $rules = self::TARGETS + ['fields' => 'nullable|array'];

        foreach (['user', 'account', 'crm_account', 'opportunity'] as $group) {
            $rules[$group] = 'sometimes|array';
        }

        foreach (preg_grep('/\.tags$/', array_keys(self::TARGETS)) as $tags) {
            $rules[$tags . '.*'] = 'string|max:100';
        }

        $mapped = self::mapPayload($importer->config ?? [], $payload);

        if (strlen((string) json_encode($mapped['fields'] ?? [])) > self::MAX_EXTRA_BYTES) {
            throw ValidationException::withMessages(['fields' => 'The additional data may not be larger than 64 KB.']);
        }

        $data = Validator::make($mapped, $rules)->validate();

        // The opportunity shows its description or the fields, so with both the extras are appended
        if (!empty($data['description']) && !empty($data['fields'])) {
            $data['description'] .= "\n\n" . json_encode($data['fields'], JSON_UNESCAPED_UNICODE);
        }

        // Only validated keys are passed on; source is always the importer's, never the caller's
        $lead = LeadImporterService::preflight($importer, $data + ['source' => $importer->source_type]);

        ImportLeadJob::dispatch($importer->id, $lead);

        return ['status' => 'queued', 'importer_id' => $importer->uuid];
    }

    /**
     * Turns the sender's JSON into the lead shape: every target of self::TARGETS is read from its mapped path, else
     * from its own name, and whatever is left over goes into "fields". "source" and "attribution" are never taken from
     * the sender.
     */
    public static function mapPayload(array $config, array $payload): array
    {
        $map = is_array($config['field_map'] ?? null) ? $config['field_map'] : [];
        $lead = [];
        $consumed = [];

        foreach (self::TARGETS as $target => $rule) {
            $paths = array_values(array_filter((array) ($map[$target] ?? []), fn ($path) => is_string($path) && $path !== ''));
            $found = self::read($payload, $paths);

            if (!$found) {
                $paths = [$target];
                $found = self::read($payload, $paths);
            }

            if (!$found) {
                continue;
            }

            array_push($consumed, ...array_keys($found));

            $values = array_values($found);

            // Several paths are only meaningful for text ("first name" + "last name")
            $value = count($values) > 1 && count(array_filter($values, 'is_scalar')) === count($values)
                ? implode(' ', $values)
                : $values[0];

            if (str_ends_with($target, '.tags')) {
                $value = is_string($value) ? array_values(array_filter(array_map('trim', explode(',', $value)))) : $value;
            } elseif ((is_int($value) || is_float($value)) && str_contains($rule, 'string')) {
                $value = (string) $value;
            }

            Arr::set($lead, $target, $value);
        }

        $rest = $payload;
        Arr::forget($rest, array_merge($consumed, ['source', 'attribution', 'fields']));

        // Objects emptied by the mapping carry no information
        $rest = array_filter($rest, fn ($value) => $value !== [] && $value !== null);

        $sent = $payload['fields'] ?? [];
        $fields = is_array($sent) ? array_merge($sent, $rest) : $rest + ['fields' => $sent];

        if ($fields) {
            $lead['fields'] = $fields;
        }

        // A sender that only gives the person's name parts still gets a lead name
        if (empty($lead['name'])) {
            $name = trim(implode(' ', array_filter(Arr::only($lead['user'] ?? [], ['name', 'surname']), 'is_string')));

            if ($name !== '') {
                $lead['name'] = $name;
            }
        }

        return $lead;
    }

    /**
     * @return array<string, mixed> the values present under the given dot paths, keyed by path
     */
    private static function read(array $payload, array $paths): array
    {
        $found = [];

        foreach ($paths as $path) {
            $value = data_get($payload, $path);

            if ($value !== null && $value !== '') {
                $found[$path] = $value;
            }
        }

        return $found;
    }

    /**
     * Creates a new token (replacing any previous one) and returns it in plain text; it cannot be read again.
     */
    public static function issueToken(Importers $importer): string
    {
        $token = Str::random(48);

        // Written through ImportersService (the only writer of the hash), as admin since the CLI has no user
        UserHelper::runAsAdmin(fn () => ImportersService::setIntakeTokenHash($importer, hash('sha256', $token)));

        return $token;
    }
}
