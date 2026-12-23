<?php
declare(strict_types=1);

final class EngineeringProjects
{
    public static function projectScope(PDO $pdo,array $user): array
    {
        $scope=Authorization::scope($pdo,(int)$user['id'],'operations.projects.view');
        if ($scope==='all') { return ['1=1',[]]; }
        if ($scope!=='assigned') { return ['0=1',[]]; }
        return ['(p.assigned_to=? OR EXISTS(SELECT 1 FROM engineering_project_tasks st WHERE st.project_id=p.id AND st.assigned_to=?))',
            [(int)$user['id'],(int)$user['id']]];
    }

    public static function project(PDO $pdo,array $user,int $id): ?array
    {
        [$scope,$args]=self::projectScope($pdo,$user);
        $query=$pdo->prepare("SELECT p.*,o.legal_name AS customer,u.display_name AS engineer FROM engineering_projects p
            JOIN crm_organizations o ON o.id=p.organization_id LEFT JOIN auth_users u ON u.id=p.assigned_to
            WHERE p.id=? AND $scope");
        $query->execute([$id,...$args]);
        return $query->fetch()?:null;
    }

    public static function assetScope(PDO $pdo,array $user): array
    {
        [$scope,$args]=self::projectScope($pdo,$user);
        if ($scope==='1=1' || $scope==='0=1') { return [$scope,$args]; }
        return ["EXISTS(SELECT 1 FROM engineering_project_assets pa JOIN engineering_projects p ON p.id=pa.project_id
            WHERE pa.asset_id=a.id AND $scope)",$args];
    }

    public static function tasks(PDO $pdo,array $user,int $project): array
    {
        if (!self::project($pdo,$user,$project)) { return []; }
        $all=Authorization::scope($pdo,(int)$user['id'],'operations.projects.view')==='all';
        $query=$pdo->prepare('SELECT t.*,u.display_name as engineer FROM engineering_project_tasks t JOIN auth_users u ON u.id=t.assigned_to
            WHERE t.project_id=?'.($all?'':' AND t.assigned_to=?').' ORDER BY t.status,t.due_date,t.id');
        $query->execute($all?[$project]:[$project,$user['id']]);
        return $query->fetchAll();
    }

    public static function createProject(PDO $pdo,array $user,array $data): int
    {
        self::requireManager($pdo,$user);
        $org=self::organization($pdo,$user,$data['organization_id']??0);
        $lead=self::engineer($pdo,$data['assigned_to']??0,false);
        $query=$pdo->prepare('INSERT INTO engineering_projects(organization_id,name,summary,site,due_date,assigned_to,created_by,created_at)
            VALUES(?,?,?,?,?,?,?,?)');
        $query->execute([$org,self::text($data,'name',180,true),self::text($data,'summary',4000),self::text($data,'site',255),
            self::date($data,'due_date'),$lead,$user['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function manageProject(PDO $pdo,array $user,int $id,string $action,array $data): void
    {
        self::requireManager($pdo,$user);
        $project=self::lockProject($pdo,$id);
        if ($action==='reopen') {
            if ($project['status']!=='Completed') { throw new DomainException('Only a completed project can be reopened.'); }
            $pdo->prepare("UPDATE engineering_projects SET status='Active',completed_at=NULL WHERE id=?")->execute([$id]);
            return;
        }
        self::assertActive($project);
        switch ($action) {
            case 'lead':
                $pdo->prepare('UPDATE engineering_projects SET assigned_to=? WHERE id=?')
                    ->execute([self::engineer($pdo,$data['assigned_to']??0,false),$id]);
                break;
            case 'complete':
                $query=$pdo->prepare("SELECT 1 FROM engineering_project_tasks WHERE project_id=? AND status<>'Done' LIMIT 1");
                $query->execute([$id]);
                if ($query->fetchColumn()) { throw new DomainException('Complete the remaining tasks first.'); }
                $pdo->prepare("UPDATE engineering_projects SET status='Completed',completed_at=? WHERE id=?")
                    ->execute([date('Y-m-d H:i:s'),$id]);
                break;
            case 'new_task':
                $engineer=self::engineer($pdo,$data['assigned_to']??0,true);
                $query=$pdo->prepare('INSERT INTO engineering_project_tasks(project_id,title,instructions,assigned_to,due_date,created_by,created_at)
                    VALUES(?,?,?,?,?,?,?)');
                $query->execute([$id,self::text($data,'title',180,true),self::text($data,'instructions',4000),$engineer,
                    self::date($data,'due_date'),$user['id'],date('Y-m-d H:i:s')]);
                $task=(int)$pdo->lastInsertId();
                self::event($pdo,$task,'assigned',$engineer,(int)$user['id'],'');
                self::notify($pdo,$engineer,$id);
                break;
            case 'link_asset':
                $asset=(int)($data['asset_id']??0);
                $query=$pdo->prepare('SELECT id FROM customer_assets WHERE id=? AND organization_id=? AND retired_at IS NULL FOR UPDATE');
                $query->execute([$asset,$project['organization_id']]);
                if (!$query->fetchColumn()) { throw new DomainException('Select an in-service asset for this organisation.'); }
                $pdo->prepare('INSERT INTO engineering_project_assets(project_id,asset_id,organization_id,linked_by,linked_at)
                    VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE asset_id=VALUES(asset_id)')
                    ->execute([$id,$asset,$project['organization_id'],$user['id'],date('Y-m-d H:i:s')]);
                break;
            default:
                throw new DomainException('Unknown project action.');
        }
    }

    public static function taskAction(PDO $pdo,array $user,int $projectId,int $taskId,string $action,array $data): void
    {
        $project=self::lockProject($pdo,$projectId);
        self::assertActive($project);
        $query=$pdo->prepare('SELECT * FROM engineering_project_tasks WHERE id=? AND project_id=? FOR UPDATE');
        $query->execute([$taskId,$projectId]);
        $task=$query->fetch();
        if (!$task || !Authorization::allows($pdo,$user,'operations.projects.view',$task)) {
            throw new DomainException('The task is unavailable.');
        }
        if ((int)($data['version']??0)!==(int)$task['version']) {
            throw new DomainException('This task changed. Reload the project before submitting again.');
        }
        $next=$task['status'];
        $engineer=(int)$task['assigned_to'];
        $note=self::text($data,'note',2000,in_array($action,['finish','reopen_task'],true));
        if (in_array($action,['reassign','reopen_task'],true)) {
            self::requireManager($pdo,$user);
            if ($action==='reassign' && $task['status']!=='Done') {
                $replacement=self::engineer($pdo,$data['assigned_to']??0,true);
                if ($replacement===$engineer) { throw new DomainException('This Engineer is already assigned.'); }
                $engineer=$replacement;
            } elseif ($action!=='reopen_task' || $task['status']!=='Done') {
                throw new DomainException('That action is unavailable for this task status.');
            }
            $next='Open';
        } else {
            if (!Authorization::allows($pdo,$user,'operations.projects.work',$task)) {
                throw new DomainException('The task is unavailable.');
            }
            $next=match([$action,$task['status']]) {
                ['start','Open']=>'In progress',
                ['finish','In progress']=>'Done',
                default=>throw new DomainException('That action is unavailable for this task status.'),
            };
        }
        $pdo->prepare('UPDATE engineering_project_tasks SET status=?,assigned_to=?,version=version+1 WHERE id=?')
            ->execute([$next,$engineer,$taskId]);
        self::event($pdo,$taskId,$action,$engineer,(int)$user['id'],$note);
        if (in_array($action,['reassign','reopen_task'],true)) { self::notify($pdo,$engineer,$projectId); }
    }

    public static function createAsset(PDO $pdo,array $user,array $data): int
    {
        self::requireManager($pdo,$user);
        $query=$pdo->prepare('INSERT INTO customer_assets(organization_id,asset_tag,name,category,model,serial_number,site,commissioned_date,created_by,created_at)
            VALUES(?,?,?,?,?,?,?,?,?,?)');
        $query->execute([self::organization($pdo,$user,$data['organization_id']??0),self::text($data,'asset_tag',80,true),
            self::text($data,'name',180,true),self::text($data,'category',100,true),self::text($data,'model',160),
            self::text($data,'serial_number',160),self::text($data,'site',255),self::date($data,'commissioned_date'),$user['id'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }

    public static function retireAsset(PDO $pdo,array $user,int $id): void
    {
        self::requireManager($pdo,$user);
        $query=$pdo->prepare('UPDATE customer_assets SET retired_at=?,retired_by=? WHERE id=? AND retired_at IS NULL');
        $query->execute([date('Y-m-d H:i:s'),$user['id'],$id]);
        if (!$query->rowCount()) { throw new DomainException('The asset is unavailable or already retired.'); }
    }

    public static function engineers(PDO $pdo): array
    {
        return $pdo->query("SELECT DISTINCT u.id,u.display_name FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id
            JOIN roles r ON r.id=ur.role_id WHERE u.active=1 AND r.active=1 AND r.role_key='engineer' ORDER BY u.display_name")->fetchAll();
    }

    private static function engineer(PDO $pdo,mixed $value,bool $required): ?int
    {
        $id=(int)$value;
        if (!$id && !$required) { return null; }
        if (!in_array($id,array_map('intval',array_column(self::engineers($pdo),'id')),true)) {
            throw new DomainException('Select an active Engineer.');
        }
        return $id;
    }

    private static function organization(PDO $pdo,array $user,mixed $value): int
    {
        $query=$pdo->prepare('SELECT id,created_by,account_manager_id,team_id FROM crm_organizations WHERE id=?');
        $query->execute([(int)$value]);
        $row=$query->fetch();
        if (!$row || !Authorization::allows($pdo,$user,'crm.organizations.view',$row)) {
            throw new DomainException('Select a permitted organisation.');
        }
        return (int)$row['id'];
    }

    private static function lockProject(PDO $pdo,int $id): array
    {
        if (!$pdo->inTransaction()) { throw new LogicException('Project changes require a transaction.'); }
        $query=$pdo->prepare('SELECT * FROM engineering_projects WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch()?:throw new DomainException('The project is unavailable.');
    }

    private static function assertActive(array $project): void
    {
        if ($project['status']!=='Active') { throw new DomainException('Reopen the project before changing work.'); }
    }

    private static function requireManager(PDO $pdo,array $user): void
    {
        if (Authorization::scope($pdo,(int)$user['id'],'operations.projects.manage')!=='all') {
            throw new DomainException('Operations manager permission is required.');
        }
    }

    private static function text(array $data,string $key,int $max,bool $required=false): string
    {
        $value=$data[$key]??'';
        if (!is_string($value) || mb_strlen(trim($value))>$max || ($required && trim($value)==='')) {
            throw new DomainException('Complete the required fields within their length limits.');
        }
        return trim($value);
    }

    private static function date(array $data,string $key): ?string
    {
        $value=self::text($data,$key,10);
        if ($value==='') { return null; }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if (!$date || $date->format('Y-m-d')!==$value) { throw new DomainException('Enter a valid date.'); }
        return $value;
    }

    private static function event(PDO $pdo,int $task,string $action,int $engineer,int $actor,string $note): void
    {
        $pdo->prepare('INSERT INTO engineering_task_events(task_id,action_key,assigned_to,note,actor_id,recorded_at) VALUES(?,?,?,?,?,?)')
            ->execute([$task,$action,$engineer,$note,$actor,date('Y-m-d H:i:s')]);
    }

    private static function notify(PDO $pdo,int $engineer,int $project): void
    {
        Notifications::create($pdo,$engineer,'project.task','Engineering task assigned','Open the project to view your assigned work.','engineering-projects.php?id='.$project);
    }
}
