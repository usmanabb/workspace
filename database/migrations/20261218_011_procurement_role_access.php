<?php
declare(strict_types=1);
return [
    'description'=>'Grant the Procurement role the existing vendor and supplier-quotation preparation permissions required by Increment 2.',
    'up'=>static function(PDO $pdo):void{
        $role=(int)$pdo->query("SELECT id FROM roles WHERE role_key='procurement'")->fetchColumn();if(!$role)throw new RuntimeException('Procurement role is unavailable.');$grant=$pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) SELECT ?,id,? FROM permissions WHERE permission_key=? ON DUPLICATE KEY UPDATE visibility_scope=VALUES(visibility_scope)');foreach(['procurement.vendors.view','procurement.vendors.create','procurement.vendors.update','procurement.supplier_quotes.view','procurement.supplier_quotes.create','procurement.supplier_quotes.update'] as $key)$grant->execute([$role,'all',$key]);
    },
    'down'=>static function(PDO $pdo):void{
        $role=(int)$pdo->query("SELECT id FROM roles WHERE role_key='procurement'")->fetchColumn();if(!$role)return;$q=$pdo->prepare('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.permission_key=?');foreach(['procurement.vendors.view','procurement.vendors.create','procurement.vendors.update','procurement.supplier_quotes.view','procurement.supplier_quotes.create','procurement.supplier_quotes.update'] as $key)$q->execute([$role,$key]);
    },
];
