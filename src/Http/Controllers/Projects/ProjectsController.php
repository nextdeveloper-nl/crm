<?php

namespace NextDeveloper\CRM\Http\Controllers\Projects;

use Illuminate\Http\Request;
use NextDeveloper\CRM\Http\Controllers\AbstractController;
use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\CRM\Http\Requests\Projects\ProjectsUpdateRequest;
use NextDeveloper\CRM\Database\Filters\ProjectsQueryFilter;
use NextDeveloper\CRM\Database\Models\Projects;
use NextDeveloper\CRM\Services\ProjectsService;
use NextDeveloper\CRM\Http\Requests\Projects\ProjectsCreateRequest;
use NextDeveloper\Commons\Http\Traits\Tags;
use NextDeveloper\Commons\Http\Traits\Addresses;

class ProjectsController extends AbstractController
{
    private $model = Projects::class;

    use Tags;

    /**
     * This method returns the list of projects.
     *
     * optional http params:
     * - paginate: If you set paginate parameter, the result will be returned paginated.
     *
     * @param  ProjectsQueryFilter $filter  An object that builds search query
     * @param  Request             $request Laravel request object, this holds all data about request. Automatically populated.
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(ProjectsQueryFilter $filter, Request $request)
    {
        $data = ProjectsService::get($filter, $request->all());

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * This function returns the list of actions that can be performed on this object.
     *
     * @return void
     */
    public function getActions()
    {
        $data = ProjectsService::getActions();

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * Makes the related action to the object
     *
     * @param  $objectId
     * @param  $action
     * @return array
     */
    public function doAction($objectId, $action)
    {
        $actionId = ProjectsService::doAction($objectId, $action, request()->all());

        return $this->withArray(
            [
            'action_id' =>  $actionId
            ]
        );
    }

    /**
     * This method receives ID for the related model and returns the item to the client.
     *
     * @param  $projectsId
     * @return mixed|null
     * @throws \Laravel\Octane\Exceptions\DdException
     */
    public function show($ref)
    {
        //  Here we are not using Laravel Route Model Binding. Please check routeBinding.md file
        //  in NextDeveloper Platform Project
        $model = ProjectsService::getByRef($ref);

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method returns the list of sub objects the related object. Sub object means an object which is preowned by
     * this object.
     *
     * It can be tags, addresses, states etc.
     *
     * @param  $ref
     * @param  $subObject
     * @return void
     */
    public function relatedObjects($ref, $subObject)
    {
        $objects = ProjectsService::relatedObjects($ref, $subObject);

        return ResponsableFactory::makeResponse($this, $objects);
    }

    /**
     * This method created Projects object on database.
     *
     * @param  ProjectsCreateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function store(ProjectsCreateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = ProjectsService::create($request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates Projects object on database.
     *
     * @param  $projectsId
     * @param  ProjectsUpdateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function update($projectsId, ProjectsUpdateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = ProjectsService::update($projectsId, $request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates Projects object on database.
     *
     * @param  $projectsId
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function destroy($projectsId)
    {
        $model = ProjectsService::delete($projectsId);

        return $this->noContent();
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * The project's task tree and the links among its tasks (Tasks and Timeline tabs).
     */
    public function plan($projectsId)
    {
        return ResponsableFactory::makeResponse($this, \NextDeveloper\CRM\Services\ProjectBoardService::plan($projectsId));
    }

    /**
     * What happened on the project, newest first (History tab).
     */
    public function history($projectsId)
    {
        return ResponsableFactory::makeResponse($this, \NextDeveloper\CRM\Services\ProjectBoardService::history($projectsId));
    }

    /**
     * The saved daily forecasts of the project, newest first: forecast finish, milestone forecasts, slip causes and the
     * warnings sent (trend line and alert history on the Projects page). ?days=30, at most 365.
     */
    public function forecasts($projectsId, \Illuminate\Http\Request $request)
    {
        return ResponsableFactory::makeResponse(
            $this,
            \NextDeveloper\CRM\Services\ProjectForecastsService::history($projectsId, (int) $request->query('days', 30))
        );
    }

    /**
     * Moves the project card to another board column / position.
     * Body: { status, sort_order? }
     */
    public function move($projectsId, \NextDeveloper\CRM\Http\Requests\Projects\ProjectsMoveRequest $request)
    {
        $data = $request->validated();

        $model = \NextDeveloper\CRM\Services\ProjectBoardService::move(
            $projectsId,
            $data['status'],
            isset($data['sort_order']) ? (int) $data['sort_order'] : null,
        );

        return ResponsableFactory::makeResponse($this, $model);
    }
}
