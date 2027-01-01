<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\Activity;
use App\Entity\Project;
use App\Entity\Team;
use App\Entity\User;
use App\Helper\ControllerHelper;
use App\Service\ActivityService;
use App\Service\FlashMessageService;
use App\Service\ProjectService;
use App\Service\TeamService;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use Slim\Views\Twig;

final class ActivitiesController
{
    private Twig $twig;
    private FlashMessageService $flash;
    private ActivityService $activityService;
    private ProjectService $projectService;
    private TeamService $teamService;
    private ControllerHelper $helper;
    /** @var array<string, string> */
    private array $options;
    /** @var array<string, string> */
    private array $translations;

    /**
     * @param Twig $twig
     * @param FlashMessageService $flash
     * @param ActivityService $activityService
     * @param ProjectService $projectService
     * @param TeamService $teamService
     * @param ControllerHelper $helper
     * @param array<string, string> $options
     * @param array<string, string> $translations
     */
    public function __construct(Twig $twig, FlashMessageService $flash, ActivityService $activityService, ProjectService $projectService, TeamService $teamService, ControllerHelper $helper, array $options, array $translations)
    {
        $this->twig = $twig;
        $this->flash = $flash;
        $this->activityService = $activityService;
        $this->projectService = $projectService;
        $this->teamService = $teamService;
        $this->helper = $helper;
        $this->options = $options;
        $this->translations = $translations;
    }

    /**
     * List activities
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function index(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $projects = $this->getAllowedProjects($currentUser);

        $teams = $this->getAllowedTeams($currentUser);

        $colors = $this->helper->parseColorChoices((string)($this->options['colorChoices'] ?? ''));

        $activities = $this->helper->isAdmin($currentUser)
            ? $this->activityService->findAllActivitiesWithTeamsCountAndProject()
            : $this->activityService->findAllActivitiesWithTeamsCountAndProjectByTeamleaderId($currentUser->getId());

        $activities = $this->addActivityLinks($request, $activities);

        return $this->twig->render($response, 'activities.html.twig', [
            'userRole'        => $currentUser->getRole(),
            'colors'          => $colors,
            'projects'        => $this->helper->mapIdNameList($projects),
            'teams'           => $this->helper->mapIdNameList($teams),
            'activities'      => $activities,
            'flashMsgSuccess' => $this->flash->getFirst('success'),
            'flashMsgError'   => $this->flash->getFirst('error'),
        ]);
    }

    /**
     * Create an activity
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function createAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $allowedProjectIds = $this->helper->extractIds($this->getAllowedProjects($currentUser));
        $allowedTeamIds = $this->helper->extractIds($this->getAllowedTeams($currentUser));
        $canCreateGlobal = $this->helper->isAdmin($currentUser);
        $teamRequired = !$this->helper->isAdmin($currentUser); // Admins may create an activity without a team, team leaders may not

        $data = (array) $request->getParsedBody();
        $errors = $this->activityService->createActivity($data, $allowedProjectIds, $allowedTeamIds, $canCreateGlobal, $teamRequired);

        if ($errors === '') {
            $this->flash->add('success', $this->translations['form_success_create_activity']);
        }
        else {
            $this->flash->add('error', $errors);
        }

        return $this->helper->redirect($request, $response, 'activities');
    }

    /**
     * Show activity details
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function activityDetails(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $activityId = (int)($args['activityId'] ?? 0);
        $activity = $this->getAccessibleActivity($currentUser, $activityId, strict: false);

        if (!$activity) {
            return $this->helper->redirect($request, $response, 'activities');
        }

        $colors = $this->helper->parseColorChoices((string)($this->options['colorChoices'] ?? ''));

        $selectedProject = $activity->getProjectId() === null
            ? ''
            : $this->projectService->findProject($activity->getProjectId());

        $selectedTeams = $this->teamService->findAllTeamsByActivityId($activity->getId());

        return $this->twig->render($response, 'activity-details.html.twig', [
            'activity'        => $activity,
            'colors'          => $colors,
            'selectedProject' => $selectedProject,
            'selectedTeams'   => $selectedTeams,
        ]);
    }

    /**
     * Show the activity edit form
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function editForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $activityId = (int)($args['activityId'] ?? 0);
        $activity = $this->getAccessibleActivity($currentUser, $activityId, strict: true);

        if (!$activity) {
            return $this->helper->redirect($request, $response, 'activities');
        }

        $teams = $this->getAllowedTeams($currentUser);

        $colors = $this->helper->parseColorChoices((string)($this->options['colorChoices'] ?? ''));

        $selectedProject = $activity->getProjectId() === null
            ? ''
            : $this->projectService->findProject($activity->getProjectId());

        $selectedTeams = $this->teamService->findAllTeamsByActivityId($activity->getId());

        return $this->twig->render($response, 'activity-edit.html.twig', [
            'activity'         => $activity,
            'colors'           => $colors,
            'selectedProject'  => $selectedProject,
            'teams'            => $this->helper->mapIdNameList($teams),
            'selectedTeams'    => $this->helper->mapIdNameList($selectedTeams),
            'selectedTeamsIds' => $this->helper->extractIds($selectedTeams),
            'flashMsgSuccess'  => $this->flash->getFirst('success'),
            'flashMsgError'    => $this->flash->getFirst('error'),
        ]);
    }

    /**
     * Update an activity
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function editAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $activityId = (int)($args['activityId'] ?? 0);
        $activity = $this->getAccessibleActivity($currentUser, $activityId, strict: true);

        if (!$activity) {
            return $this->helper->redirect($request, $response, 'activities');
        }

        $data = (array) $request->getParsedBody();

        $allowedTeamIds = $this->helper->extractIds($this->getAllowedTeams($currentUser));
        $teamRequired = !$this->helper->isAdmin($currentUser); // Admins may leave an activity without a team, team leaders may not

        $errors = $this->activityService->updateActivity($activity, $data, $allowedTeamIds, $teamRequired);
        if ($errors === '') {
            $this->flash->add('success', $this->translations['form_success_update']);
            return $this->helper->redirect($request, $response, 'activities');
        }

        $this->flash->add('error', $errors);
        return $this->helper->redirect($request, $response, 'activities_edit', ['activityId' => $activityId]);
    }

    // Helpers
    /**
     * Add edit and view links to each activity row
     *
     * @param ServerRequestInterface $request
     * @param array<int, array<string, mixed>> $activities Activity rows
     * @return array<int, array<string, mixed>> Activity rows with 'editLink' and 'viewLink'
     */
    private function addActivityLinks(ServerRequestInterface $request, array $activities): array
    {
        foreach ($activities as &$activity) {
            if (!isset($activity['id'])) {
                continue;
            }
            $id = (int) $activity['id'];

            $activity['editLink'] = $this->helper->getUrlFor($request, 'activities_edit', ['activityId' => $id]);
            $activity['viewLink'] = $this->helper->getUrlFor($request, 'activities_details', ['activityId' => $id]);
        }
        unset($activity);

        return $activities;
    }

    private function getAccessibleActivity(User $user, int $activityId, bool $strict): Activity|false
    {
        if ($activityId <= 0) {
            return false;
        }

        if ($this->helper->isAdmin($user)) {
            return $this->activityService->findActivity($activityId);
        }

        return $strict
            ? $this->activityService->findOneByIdAndTeamleaderIdStrict($activityId, $user->getId())
            : $this->activityService->findOneByIdAndTeamleaderId($activityId, $user->getId());
    }

    /**
     * Get projects the user is allowed to use
     * - admin: all visible projects
     * - teamlead: visible projects within their scope
     *
     * @param User $user
     * @return array<int, Project> Project entities indexed by id
     */
    private function getAllowedProjects(User $user): array
    {
        return $this->helper->isAdmin($user)
            ? $this->projectService->findAll(1)
            : $this->projectService->findAllByTeamleaderId($user->getId(), 1);
    }

    /**
     * Get teams the user is allowed to use
     * - admin: all teams
     * - teamlead: teams they lead
     *
     * @param User $user
     * @return array<int, Team> Team entities indexed by id
     */
    private function getAllowedTeams(User $user): array
    {
        return $this->helper->isAdmin($user)
            ? $this->teamService->findAllTeams()
            : $this->teamService->findAllTeamsByTeamleaderId($user->getId());
    }
}
