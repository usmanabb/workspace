<?php
declare(strict_types=1);

return [
    'description'=>'Retain completed site visits, operational photos and immutable service reports.',
    'up'=>static function(PDO $pdo): void {
        $pdo->exec("CREATE TABLE service_visits (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id BIGINT UNSIGNED NOT NULL,
            submission_key CHAR(32) NOT NULL,
            recorded_by INT UNSIGNED NOT NULL,
            recorded_at DATETIME NOT NULL,
            started_at DATETIME NOT NULL,
            ended_at DATETIME NOT NULL,
            work_notes TEXT NOT NULL,
            materials TEXT NOT NULL,
            acknowledgement_name VARCHAR(160) NOT NULL,
            acknowledgement_reference VARCHAR(255) NOT NULL,
            pdf_sha256 CHAR(64) NOT NULL DEFAULT '',
            pdf_blob LONGBLOB NULL,
            UNIQUE KEY uq_visit_submission(ticket_id,submission_key),
            FOREIGN KEY(ticket_id) REFERENCES service_tickets(id),
            FOREIGN KEY(recorded_by) REFERENCES auth_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE service_visit_photos (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            visit_id BIGINT UNSIGNED NOT NULL,
            mime_type VARCHAR(30) NOT NULL,
            sha256 CHAR(64) NOT NULL,
            image_blob MEDIUMBLOB NOT NULL,
            INDEX idx_visit_photo(visit_id,id),
            FOREIGN KEY(visit_id) REFERENCES service_visits(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'down'=>static function(PDO $pdo): void {
        if ((int)$pdo->query('SELECT COUNT(*) FROM service_visits')->fetchColumn()>0) {
            throw new RuntimeException('Preserve service visit records before rolling back.');
        }
        $pdo->exec('DROP TABLE service_visit_photos, service_visits');
    },
];
