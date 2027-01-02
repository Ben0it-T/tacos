<?php
declare(strict_types=1);

namespace App\Repository;

use App\Entity\Activity;
use Psr\Log\LoggerInterface;

use PDO;

final class ActivityRepository
{
    private PDO $pdo;
    private LoggerInterface $logger;

    public function __construct(PDO $pdo, LoggerInterface $logger) {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }

    /**
     * Find Activity by id
     *
     * @param int $id
     * @return Activity|false Activity entity or false
     */
    public function find(int $id): Activity|false {
        $sql = 'SELECT a.* FROM `tacos_activities` a WHERE a.`id` = :id LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id' => $id
        ]);
        $row = $stmt->fetch();

        if ($row) {
            return $this->buildEntity($row);
        }
        else {
            return false;
        }
    }

    /**
     * Find One Activity by id and User id
     *
     * @param int $activityId
     * @param int $userId
     * @return Activity|false Activity entity or false
     */
    public function findOneByIdAndUserId(int $activityId, int $userId): Activity|false {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :userId ';
        $sql .= 'WHERE a.`id` = :activityId AND (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        $sql .= 'LIMIT 1';

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            'activityId' => $activityId,
            'userId' => $userId
        ]);
        $row = $stmt->fetch();

        if ($row) {
            return $this->buildEntity($row);
        }
        else {
            return false;
        }
    }

    /**
     * Find One Activity by id and teamleader id
     * Note : accepts activities without a team
     *
     * Visibility rules:
     *  - activity without team => visible to all
     *  - activity with team    => visible only if user is teamlead of at least one activity team
     *  - project activity      => same rules AND user can access the project
     *
     * @param int $activityId
     * @param int $teamleaderId
     * @return Activity|false Activity entity or false
     */
    public function findOneByIdAndTeamleaderId(int $activityId, int $teamleaderId): Activity|false {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :teamleaderId AND ut.`teamlead` = 1 ';
        $sql .= 'WHERE a.`id` = :activityId AND (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        $sql .= $this->projectScopeSql(true);
        $sql .= 'LIMIT 1';

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute(array_merge([
            'activityId' => $activityId,
            'teamleaderId' => $teamleaderId
        ], $this->projectScopeParams($teamleaderId)));
        $row = $stmt->fetch();

        if ($row) {
            return $this->buildEntity($row);
        }
        else {
            return false;
        }
    }

    /**
     * Find One Activity by id user id is teamleader
     * Note : requires teamlead on at least one team
     *
     * Visibility rules:
     *  - global activity  => never (managed by admins only)
     *  - project activity => user is teamlead of at least one activity team AND can access the project
     *
     * @param int $activityId
     * @param int $teamleaderId
     * @return Activity|false Activity entity or false
     */
    public function findOneByIdAndTeamleaderIdStrict(int $activityId, int $teamleaderId): Activity|false {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :teamleaderId AND ut.`teamlead` = 1 ';
        $sql .= 'WHERE a.`id` = :activityId AND a.`project_id` IS NOT NULL ';
        $sql .= $this->projectScopeSql(true);
        $sql .= 'LIMIT 1';

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute(array_merge([
            'activityId' => $activityId,
            'teamleaderId' => $teamleaderId
        ], $this->projectScopeParams($teamleaderId)));
        $row = $stmt->fetch();

        if ($row) {
            return $this->buildEntity($row);
        }
        else {
            return false;
        }
    }



    /**
     * Find All Activities
     *
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAll(?int $visible = null): array {
        $sql  = 'SELECT a.* FROM `tacos_activities` a ';
        if (!is_null($visible)) {
            $sql .= 'WHERE a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC, a.`number` ASC';

        $stmt = $this->pdo->prepare($sql);
        $params = array();
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All Activities by Project id
     * Activities linked to a project
     * = projet "global activities" + project "project activities"
     *
     * @param int  $projectId
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllByProjectId(int $projectId, ?int $visible = null): array {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_projects_activities` pa ON pa.`activity_id` = a.`id` ';
        $sql .= 'WHERE pa.`project_id` = :projectId ';
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = ['projectId' => $projectId];
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All 'Project Activities' by projectId
     *
     * @param int  $projectId
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllProjectActivitiesByProjectId(int $projectId, ?int $visible = null): array {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'WHERE a.`project_id` = :projectId ';
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = ['projectId' => $projectId];
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All 'Global Activities'
     *
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllGlobalActivities(?int $visible = null): array {
        $sql  = 'SELECT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'WHERE a.`project_id` IS NULL ';
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = array();
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All Activities by User Id
     *
     * Visibility rules:
     *  - activity without team => visible to all
     *  - activity with team    => visible only if user is member of at least one activity team
     *  - project activity      => same rules AND user can access the project
     *
     * @param int  $userId
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllByUserId(int $userId, ?int $visible = null): array {
        $sql  = 'SELECT DISTINCT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :userId ';
        $sql .= 'WHERE (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        $sql .= $this->projectScopeSql();
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = array_merge(['userId' => $userId], $this->projectScopeParams($userId));
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All Activities by Teamleader Id
     *
     * Visibility rules:
     *  - activity without team => visible to all
     *  - activity with team    => visible only if user is teamlead of at least one activity team
     *  - project activity      => same rules AND user can access the project
     *
     * @param int  $teamleaderId
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllByTeamleaderId(int $teamleaderId, ?int $visible = null): array {
        $sql  = 'SELECT DISTINCT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :teamleaderId AND ut.`teamlead` = 1 ';
        $sql .= 'WHERE (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        $sql .= $this->projectScopeSql(true);
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = array_merge(['teamleaderId' => $teamleaderId], $this->projectScopeParams($teamleaderId));
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }

    /**
     * Find All Activities by User Id and by Project Id
     *
     * @param int  $userId
     * @param int  $projectId
     * @param ?int $visible
     * @return array<int, Activity> Activity entities indexed by id
     */
    public function findAllByUserIdAndProjectId(int $userId, int $projectId, ?int $visible = null): array {
        $sql  = 'SELECT DISTINCT a.* ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_projects_activities` pa ON pa.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :userId ';
        $sql .= 'WHERE pa.`project_id` = :projectId AND (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        if (!is_null($visible)) {
            $sql .= 'AND a.`visible` = :visible ';
        }
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);

        $params = array(
            'projectId' => $projectId,
            'userId' => $userId
        );
        if (!is_null($visible)) {
            $params['visible'] = $visible;
        }

        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $activities = array();
        foreach ($rows as $row) {
            $activities[$row['id']] = $this->buildEntity($row);
        }

        return $activities;
    }



    /**
     * Find All Team ids by activity id
     *
     * @param int $activityId
     * @return array<int, int> Team ids
     */
    public function findAllTeamIdsByActivityId(int $activityId): array {
        $sql  = 'SELECT at.`team_id` ';
        $sql .= 'FROM `tacos_activities_teams` at ';
        $sql .= 'WHERE at.`activity_id` = :activityId';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'activityId' => $activityId,
        ]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Find All Activities with Teams count and Project
     *
     * @return array<int, array<string, mixed>> Activity rows (id, name, color, number, comment, visible, projectName, projectColor, projectVisible, teamsCount)
     */
    public function findAllActivitiesWithTeamsCountAndProject(): array {
        $sql  = 'SELECT a.`id`, a.`name`, a.`color`, a.`number`, a.`comment`, a.`visible`, ';
        $sql .= 'p.`name` as projectName , p.`color` as projectColor, p.`visible` as projectVisible, ';
        $sql .= 'COUNT(DISTINCT at.`team_id`) AS teamsCount ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_projects` p ON p.`id` = a.`project_id` ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'GROUP BY a.`id` ';
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Find All Activities with Teams count and Project by Teamleader id
     *
     * Visibility rules:
     *  - activity without team => visible to all
     *  - activity with team    => visible only if user is teamlead of at least one activity team
     *  - project activity      => same rules AND user can access the project
     *
     * @param int $teamleaderId
     * @return array<int, array<string, mixed>> Activity rows (id, name, color, number, comment, visible, projectName, projectColor, projectVisible, teamsCount)
     */
    public function findAllActivitiesWithTeamsCountAndProjectByTeamleaderId(int $teamleaderId): array {
        $sql  = 'SELECT a.`id`, a.`name`, a.`color`, a.`number`, a.`comment`, a.`visible`, ';
        $sql .= 'p.`name` as projectName , p.`color` as projectColor, p.`visible` as projectVisible, ';
        $sql .= 'COUNT(DISTINCT at.`team_id`) AS teamsCount ';
        $sql .= 'FROM `tacos_activities` a ';
        $sql .= 'LEFT JOIN `tacos_projects` p ON p.`id` = a.`project_id` ';
        $sql .= 'LEFT JOIN `tacos_activities_teams` at ON at.`activity_id` = a.`id` ';
        $sql .= 'LEFT JOIN `tacos_users_teams` ut ON ut.`team_id` = at.`team_id` AND ut.`user_id` = :teamleaderId AND ut.`teamlead` = 1 ';
        $sql .= 'WHERE (ut.`user_id` IS NOT NULL OR at.`activity_id` IS NULL) ';
        $sql .= $this->projectScopeSql(true);
        $sql .= 'GROUP BY a.`id` ';
        $sql .= 'ORDER BY a.`name` ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([
            'teamleaderId' => $teamleaderId
        ], $this->projectScopeParams($teamleaderId)));
        return $stmt->fetchAll();
    }



    /**
     * Insert Activity
     *
     * @param Activity $activity
     * @return string|false Last insert ID on success, false on failure
     */
    public function insert(Activity $activity): string|false {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO `tacos_activities` (`id`, `project_id`, `name`, `color`, `number`, `comment`, `visible`, `created_at`) VALUES (NULL, :projectId, :name, :color, :number, :comment, :visible, :createdAt)');
            $res = $stmt->execute([
                'projectId' => $activity->getProjectId(),
                'name'      => $activity->getName(),
                'color'     => $activity->getColor(),
                'number'    => $activity->getNumber(),
                'comment'   => $activity->getComment(),
                'visible'   => $activity->getVisible(),
                'createdAt' => $activity->getCreatedAt()
            ]);

            if (!$res) {
                $this->logger->error(
                    '[ActivityRepository] Failed to insert activity (execute returned false)',
                    [
                        'name'      => $activity->getName(),
                        'errorInfo' => $stmt->errorInfo(),
                    ]
                );
                return false;
            }

            return $this->pdo->lastInsertId();
        } catch (\Throwable $e) {
            $this->logger->error(
                '[ActivityRepository] Failed to insert activity (exception)',
                [
                    'name'              => $activity->getName(),
                    'exception_class'   => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code'    => $e->getCode(),
                    'exception'         => $e,
                ]
            );
            return false;
        }
    }

    /**
     * Update Activity
     *
     * @param Activity $activity
     * @return bool
     */
    public function updateActivity(Activity $activity): bool {
        try {
            $stmt = $this->pdo->prepare('UPDATE `tacos_activities` SET `tacos_activities`.`name` = :name, `tacos_activities`.`color` = :color, `tacos_activities`.`number` = :number, `tacos_activities`.`comment` = :comment, `tacos_activities`.`visible` = :visible WHERE `tacos_activities`.`id` = :id');
            $res = $stmt->execute([
                'name'    => $activity->getName(),
                'color'   => $activity->getColor(),
                'number'  => $activity->getNumber(),
                'comment' => $activity->getComment(),
                'visible' => $activity->getVisible(),
                'id'      => $activity->getId()
            ]);

            if (!$res) {
                $this->logger->error(
                    '[ActivityRepository] Failed to update activity (execute returned false)',
                    [
                        'id'        => $activity->getId(),
                        'name'      => $activity->getName(),
                        'errorInfo' => $stmt->errorInfo(),
                    ]
                );
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->logger->error(
                '[ActivityRepository] Failed to update activity (exception)',
                [
                    'id'                => $activity->getId(),
                    'name'              => $activity->getName(),
                    'exception_class'   => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code'    => $e->getCode(),
                    'exception'         => $e,
                ]
            );
            return false;
        }
    }


    /**
     * Insert Teams
     *
     * @param int $activityId
     * @param array<int, int> $data Team ids
     * @return bool
     */
    public function insertTeams(int $activityId, array $data): bool {
        if ($data === []) {
            return true;
        }

        // cast & clean ids
        $teamIds = array_map(
            static function ($teamId): int {
                return (int) $teamId;
            },
            $data
        );
        $teamIds = array_unique($teamIds);
        $teamIds = array_values($teamIds);

        $startedTx = false;

        try {
            if (!$this->pdo->inTransaction()) {
                // Todo: move transaction to service
                $this->pdo->beginTransaction();
                $startedTx = true;
            }

            $stmt = $this->pdo->prepare('INSERT INTO `tacos_activities_teams` (`activity_id`, `team_id`) VALUES (:activityId, :teamId)');

            foreach ($teamIds as $teamId) {
                $res = $stmt->execute([
                    'activityId' => $activityId,
                    'teamId'     => $teamId
                ]);

                if (!$res) {
                    $this->logger->error(
                        '[ActivityRepository] Failed to insert team link (execute returned false)',
                        [
                            'activityId' => $activityId,
                            'teamId'     => $teamId,
                            'errorInfo'  => $stmt->errorInfo(),
                        ]
                    );

                    if ($startedTx) {
                        $this->pdo->rollBack();
                    }
                    return false;
                }
            }

            if ($startedTx) {
                $this->pdo->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->logger->error(
                '[ActivityRepository] Failed to insert teams link (exception)',
                [
                    'activityId'         => $activityId,
                    'teamIds'            => $teamIds,
                    'exception_class'    => $e::class,
                    'exception_message'  => $e->getMessage(),
                    'exception_code'     => $e->getCode(),
                    'exception'          => $e,
                ]
            );

            return false;
        }
    }

    /**
     * Update Teams
     *
     * @param int $activityId
     * @param array<int, int> $data Team ids
     * @return bool
     */
    public function updateTeams(int $activityId, array $data): bool {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare('DELETE FROM `tacos_activities_teams` WHERE `tacos_activities_teams`.`activity_id` = :activityId');
            $res = $stmt->execute([
                'activityId' => $activityId
            ]);

            if (!$res) {
                $this->logger->error(
                    '[ActivityRepository] Failed to delete activity teams links (execute returned false)',
                    [
                        'activityId' => $activityId,
                        'errorInfo'  => $stmt->errorInfo(),
                    ]
                );
                $this->pdo->rollBack();
                return false;
            }

            if (count($data) > 0) {
                if (!$this->insertTeams($activityId, $data)) {
                    $this->pdo->rollBack();
                    return false;
                }
            }
            $this->pdo->commit();
            return true;

        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $this->logger->error(
                '[ActivityRepository] Failed to update activity teams links (exception)',
                [
                    'activityId'         => $activityId,
                    'teamCount'          => count($data),
                    'exception_class'    => $e::class,
                    'exception_message'  => $e->getMessage(),
                    'exception_code'     => $e->getCode(),
                    'exception'          => $e,
                ]
            );

            return false;
        }
    }



    /**
     * SQL condition: global activity, or activity of a project the user can access
     * Must be used with projectScopeParams()
     *
     * Visibility rules:
     *  - global activity  => no project restriction
     *  - project activity => visible if customer AND project are each without team, or with a team of the user
     *
     * @param bool $teamlead Only the teams led by the user
     * @return string
     */
    private function projectScopeSql(bool $teamlead = false): string {
        $led = $teamlead ? 'AND su.`teamlead` = 1 ' : '';

        $sql  = 'AND (a.`project_id` IS NULL OR EXISTS (';
        $sql .= 'SELECT 1 FROM `tacos_projects` sp WHERE sp.`id` = a.`project_id` ';
        $sql .= 'AND (NOT EXISTS (SELECT 1 FROM `tacos_customers_teams` st WHERE st.`customer_id` = sp.`customer_id`) ';
        $sql .= 'OR EXISTS (SELECT 1 FROM `tacos_customers_teams` st JOIN `tacos_users_teams` su ON su.`team_id` = st.`team_id` ';
        $sql .= 'WHERE st.`customer_id` = sp.`customer_id` AND su.`user_id` = :scopeUserId1 ' . $led . ')) ';
        $sql .= 'AND (NOT EXISTS (SELECT 1 FROM `tacos_projects_teams` st WHERE st.`project_id` = sp.`id`) ';
        $sql .= 'OR EXISTS (SELECT 1 FROM `tacos_projects_teams` st JOIN `tacos_users_teams` su ON su.`team_id` = st.`team_id` ';
        $sql .= 'WHERE st.`project_id` = sp.`id` AND su.`user_id` = :scopeUserId2 ' . $led . ')) ';
        $sql .= ')) ';

        return $sql;
    }

    /**
     * Parameters of the SQL condition
     * Must be used with projectScopeSql()
     *
     * @param int $userId
     * @return array<string, int>
     */
    private function projectScopeParams(int $userId): array {
        return ['scopeUserId1' => $userId, 'scopeUserId2' => $userId];
    }

    /**
     * Creates Activity object
     *
     * @param array<string, mixed> $row
     * @return Activity
     */
    protected function buildEntity(array $row): Activity {
        $activity = new Activity();
        $activity->setId($row['id']);
        $activity->setProjectId($row['project_id']);
        $activity->setName($row['name']);
        $activity->setColor($row['color']);
        $activity->setNumber(isset($row['number']) ? $row['number'] : null);
        $activity->setComment(isset($row['comment']) ? $row['comment'] : null);
        $activity->setVisible((int) $row['visible']);
        $activity->setCreatedAt(isset($row['created_at']) ? $row['created_at'] : null);

        return $activity;
    }
}
