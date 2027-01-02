<?php
declare(strict_types=1);

namespace App\Controller;

use App\Helper\ControllerHelper;
use App\Service\CustomerService;
use App\Service\FlashMessageService;
use App\Service\ProjectService;
use App\Service\TeamService;
use App\Service\UserService;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use Slim\Views\Twig;

final class TeamsController
{
    private Twig $twig;
    private FlashMessageService $flash;
    private CustomerService $customerService;
    private ProjectService $projectService;
    private TeamService $teamService;
    private UserService $userService;
    private ControllerHelper $helper;
    /** @var array<string, string> */
    private array $options;
    /** @var array<string, string> */
    private array $translations;

    /**
     * @param Twig $twig
     * @param FlashMessageService $flash
     * @param CustomerService $customerService
     * @param ProjectService $projectService
     * @param TeamService $teamService
     * @param UserService $userService
     * @param ControllerHelper $helper
     * @param array<string, string> $options
     * @param array<string, string> $translations
     */
    public function __construct(Twig $twig, FlashMessageService $flash, CustomerService $customerService, ProjectService $projectService, TeamService $teamService, UserService $userService, ControllerHelper $helper, array $options, array $translations)
    {
        $this->twig = $twig;
        $this->flash = $flash;
        $this->customerService = $customerService;
        $this->projectService = $projectService;
        $this->teamService = $teamService;
        $this->userService = $userService;
        $this->helper = $helper;
        $this->options = $options;
        $this->translations = $translations;
    }

    /**
     * List teams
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

        $teams = $this->helper->isAdmin($currentUser)
            ? $this->teamService->findAllTeamsWithUserCountAndTeamleads()
            : $this->teamService->findAllTeamsWithUserCountAndTeamleadsByTeamleaderId($currentUser->getId());

        $teams = $this->addTeamLinks($request, $teams);

        $users = $this->userService->findAllUsers(1);

        $colors = $this->helper->parseColorChoices((string)($this->options['colorChoices'] ?? ''));

        return $this->twig->render($response, 'teams.html.twig', [
            'canCreateTeam'         => $this->helper->isAdmin($currentUser),
            'colors'                => $colors,
            'teams'                 => $teams,
            'users'                 => $this->helper->mapIdNameList($users),
            'allowedTeamleadersIds' => $this->getAllowedTeamleadersIds(),
            'flashMsgSuccess'       => $this->flash->getFirst('success'),
            'flashMsgWarning'       => $this->flash->getFirst('warning'),
            'flashMsgError'         => $this->flash->getFirst('error'),
        ]);
    }

    /**
     * Create a team
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function createAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $allowedMembersIds = $this->helper->extractIds($this->userService->findAllUsers(1));

        $errors = $this->teamService->createTeam($data, $allowedMembersIds, $this->getAllowedTeamleadersIds());

        if ($errors === '') {
            $this->flash->add('success', $this->translations['form_success_create_team']);
            $this->warnTeamWithoutActiveTeamleader($data);
        }
        else {
            $this->flash->add('error', $errors);
        }

        return $this->helper->redirect($request, $response, 'teams');
    }

    /**
     * Show team details
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function teamsDetails(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $currentUser = $this->helper->getCurrentUser();
        if (!$currentUser) {
            return $this->helper->redirect($request, $response, 'login');
        }

        $teamId = (int)($args['teamId'] ?? 0);
        $team = $this->helper->isAdmin($currentUser)
            ? $this->teamService->findTeam($teamId)
            : $this->teamService->findTeamByIdAndTeamleader($teamId, $currentUser->getId());

        if (!$team) {
            return $this->helper->redirect($request, $response, 'teams');
        }

        $teamMembers = $this->userService->findAllUsersByTeamId($team->getId());
        $teamleaders = $this->userService->findAllTeamleadersByTeamId($team->getId());
        $customers   = $this->customerService->findAllByTeamId($team->getId());
        $projects    = $this->projectService->findAllProjectsWithCustomerByTeamId($team->getId());

        return $this->twig->render($response, 'team-details.html.twig', [
            'team'        => $team,
            'teamMembers' => $teamMembers,
            'teamleaders' => $teamleaders,
            'customers'   => $customers,
            'projects'    => $projects,
        ]);
    }

    /**
     * Show the team edit form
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

        $teamId = (int)($args['teamId'] ?? 0);

        $team = $this->helper->isAdmin($currentUser)
            ? $this->teamService->findTeam($teamId)
            : $this->teamService->findTeamByIdAndTeamleader($teamId, $currentUser->getId());

        if (!$team) {
            return $this->helper->redirect($request, $response, 'teams');
        }

        $users = $this->userService->findAllUsers(1);

        $teamMembers = $this->userService->findAllUsersByTeamId($team->getId());
        $teamMembersIds = array_map(static fn($t) => $t['id'], $teamMembers);

        $teamleaders = $this->userService->findAllTeamleadersByTeamId($team->getId());

        $colors = $this->helper->parseColorChoices((string)($this->options['colorChoices'] ?? ''));

        return $this->twig->render($response, 'team-edit.html.twig', [
            'team'                  => $team,
            'colors'                => $colors,
            'canEditMembers'        => $this->helper->isAdmin($currentUser),
            'users'                 => $this->helper->mapIdNameList($users),
            'teamMembers'           => $teamMembers,
            'teamMembersIds'        => $teamMembersIds,
            'teamleaders'           => $teamleaders,
            'allowedTeamleadersIds' => $this->getAllowedTeamleadersIds(),
            'flashMsgSuccess'       => $this->flash->getFirst('success'),
            'flashMsgError'         => $this->flash->getFirst('error'),
        ]);
    }

    /**
     * Update a team (name, color and members)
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

        $teamId = (int)($args['teamId'] ?? 0);

        $team = $this->helper->isAdmin($currentUser)
            ? $this->teamService->findTeam($teamId)
            : $this->teamService->findTeamByIdAndTeamleader($teamId, $currentUser->getId());

        if (!$team) {
            return $this->helper->redirect($request, $response, 'teams');
        }

        $data = (array) $request->getParsedBody();
        $canEditMembers = $this->helper->isAdmin($currentUser); // Team leaders only change the name and the color
        $allowedMembersIds = array_merge(
            $this->helper->extractIds($this->userService->findAllUsers(1)),
            array_column($this->userService->findAllUsersByTeamId($team->getId()), 'id') // Current members stay allowed, even disabled
        );

        $errors = $this->teamService->updateTeam($team, $data, $allowedMembersIds, $this->getAllowedTeamleadersIds(), $canEditMembers);
        if ($errors === '') {
            $this->flash->add('success', $this->translations['form_success_update']);
            if ($canEditMembers) {
                $this->warnTeamWithoutActiveTeamleader($data);
            }
            return $this->helper->redirect($request, $response, 'teams');
        }

        $this->flash->add('error', $errors);
        return $this->helper->redirect($request, $response, 'teams_edit', ['teamId' => $teamId]);
    }

    // Helpers
    /**
     * Get ids of the users allowed to lead a team: team leaders and admins (by role), disabled users included
     *
     * @return array<int, int> User ids
     */
    private function getAllowedTeamleadersIds(): array
    {
        $teamleaders = array_filter($this->userService->findAllUsers(), fn($u) => !$this->helper->isUser($u));

        return $this->helper->extractIds($teamleaders);
    }

    /**
     * Warn when the saved team has no active team leader: nobody can see its timesheets
     *
     * @param array<string, mixed> $data Parsed form data
     * @return void
     */
    private function warnTeamWithoutActiveTeamleader(array $data): void
    {
        $members = (array) ($data['team_edit_form']['members'] ?? []);
        $selectedTeamleadersIds = array_keys(array_filter($members, static fn($m) => is_array($m) && !empty($m['teamlead'])));
        $activeUsersIds = $this->helper->extractIds($this->userService->findAllUsers(1));

        if (array_intersect($selectedTeamleadersIds, $activeUsersIds, $this->getAllowedTeamleadersIds()) === []) {
            $this->flash->add('warning', $this->translations['form_warning_team_without_teamleader']);
        }
    }

    /**
     * Add edit and view links to each team row
     *
     * @param ServerRequestInterface $request
     * @param array<int, array<string, mixed>> $teams Team rows
     * @return array<int, array<string, mixed>> Team rows with 'editLink' and 'viewLink'
     */
    private function addTeamLinks(ServerRequestInterface $request, array $teams): array
    {
        foreach ($teams as &$team) {
            if (!isset($team['id'])) {
                continue;
            }
            $id = (int) $team['id'];

            $team['editLink'] = $this->helper->getUrlFor($request, 'teams_edit', ['teamId' => $id]);
            $team['viewLink'] = $this->helper->getUrlFor($request, 'teams_details', ['teamId' => $id]);
        }
        unset($team);

        return $teams;
    }
}
