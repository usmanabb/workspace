<?php
declare(strict_types=1);

return [
    'description' => 'Establish a stable issuing company and immutable profile revisions.',
    'up' => static function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS companies (
            id INT UNSIGNED NOT NULL PRIMARY KEY
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS company_profile_revisions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            details_json JSON NOT NULL,
            logo_mime VARCHAR(16) NULL,
            logo_data MEDIUMBLOB NULL,
            saved_by INT UNSIGNED NULL,
            saved_at DATETIME NOT NULL,
            INDEX(company_id,id),
            FOREIGN KEY(company_id) REFERENCES companies(id),
            FOREIGN KEY(saved_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec('INSERT IGNORE INTO companies(id) VALUES(1)');
        $logo = file_get_contents(__DIR__ . '/../../assets/image1.png');
        if ($logo === false) throw new RuntimeException('The current DubaiTech logo is unavailable.');
        $profile = [
            'legal_name'=>'DT IT Solutions and Services FZE','display_name'=>'DubaiTech',
            'registration_id'=>'','trn'=>'104142370600003','brand_color'=>'#253b80',
            'street1'=>'Block B, Office B18-153','street2'=>'University City',
            'city'=>'Sharjah','region'=>'Sharjah','postal_code'=>'','country'=>'United Arab Emirates',
            'phone'=>'+971 50 490 1227','email'=>'vishal@dubaitech.ae','website'=>'https://dubaitech.ae',
            'email_domain'=>'dubaitech.ae',
        ];
        $pdo->prepare("INSERT INTO company_profile_revisions(company_id,details_json,logo_mime,logo_data,saved_at)
            SELECT 1,?,'image/png',?,NOW() WHERE NOT EXISTS (SELECT 1 FROM company_profile_revisions WHERE company_id=1)")
            ->execute([json_encode($profile,JSON_THROW_ON_ERROR), $logo]);
        $pdo->exec("INSERT IGNORE INTO permissions(permission_key,module_key,action_key,description,is_sensitive,created_at)
            VALUES('admin.company.manage','admin','manage','View and update the issuing company profile.',1,NOW())");
        $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id,visibility_scope)
            SELECT r.id,p.id,'all' FROM roles r CROSS JOIN permissions p
            WHERE r.role_key='admin' AND p.permission_key='admin.company.manage'");
    },
    'down' => static function (PDO $pdo): void {
        throw new RuntimeException('Company profile revisions may be referenced by quotations. Restore the pre-migration backup to roll back.');
    },
];
