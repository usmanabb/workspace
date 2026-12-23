<?php
declare(strict_types=1);

return [
    'description'=>'Retain submitted and issued addenda linked to immutable service visit reports.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE service_visit_addenda (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, visit_id BIGINT UNSIGNED NOT NULL,
            submission_key CHAR(32) NOT NULL, kind VARCHAR(20) NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'Submitted',
            original_sha256 CHAR(64) NOT NULL, supersedes_id BIGINT UNSIGNED NULL,
            customer_representative VARCHAR(160) NOT NULL, acknowledged_on DATE NULL,
            evidence_reference VARCHAR(255) NOT NULL, evidence_blob MEDIUMBLOB NULL, evidence_sha256 CHAR(64) NULL,
            explanation TEXT NOT NULL, correction_reason VARCHAR(500) NOT NULL,
            submitted_by INT UNSIGNED NOT NULL, submitted_at DATETIME NOT NULL,
            decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, decision_note VARCHAR(500) NULL,
            pdf_blob MEDIUMBLOB NULL, pdf_sha256 CHAR(64) NULL,
            UNIQUE KEY uq_addendum_submission(visit_id,submission_key), INDEX idx_addendum_visit(visit_id,id),
            UNIQUE KEY uq_addendum_visit_id(id,visit_id),
            FOREIGN KEY(visit_id) REFERENCES service_visits(id),
            FOREIGN KEY(supersedes_id,visit_id) REFERENCES service_visit_addenda(id,visit_id),
            FOREIGN KEY(submitted_by) REFERENCES auth_users(id),
            FOREIGN KEY(decided_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM service_visit_addenda')->fetchColumn()>0) {
            throw new RuntimeException('Preserve service report addenda before rolling back.');
        }
        $pdo->exec('DROP TABLE service_visit_addenda');
    },
];
