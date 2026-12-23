<?php
declare(strict_types=1);
return [
    'description'=>'Allow Accountant users to enter the workspace and review procurement sources required for their controls.',
    'up'=>static function(PDO $pdo):void{
        $role=(int)$pdo->query("SELECT id FROM roles WHERE role_key='accountant'")->fetchColumn();if(!$role)throw new RuntimeException('Accountant role is unavailable.');$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(['workspace.view','global.search','notifications.view','procurement.vendors.view','procurement.supplier_quotes.view'] as $key)$grant->execute([$role,'all',$key]);
    },
    'down'=>static function(PDO $pdo):void{
        $role=(int)$pdo->query("SELECT id FROM roles WHERE role_key='accountant'")->fetchColumn();if(!$role)return;$q=$pdo->prepare('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.permission_key=?');foreach(['workspace.view','global.search','notifications.view','procurement.vendors.view','procurement.supplier_quotes.view'] as $key)$q->execute([$role,$key]);
    },
];
