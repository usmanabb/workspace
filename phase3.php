<?php

declare(strict_types=1);

function phase3_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT id FROM crm_organizations LIMIT 1');
        $pdo->query('SELECT id FROM sales_opportunities LIMIT 1');
        $pdo->query('SELECT id FROM crm_tasks LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function phase3_require_ready(PDO $pdo): void
{
    if (phase3_ready($pdo)) return;
    http_response_code(503);
    head('Database update required');
    echo '<section class="card narrow"><h1>Phase 3 database update required</h1><p>Run the versioned database migrations before using CRM organisations, opportunities or tasks.</p></section>';
    foot();
    exit;
}

function phase3_increment2_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT id FROM crm_interactions LIMIT 1');
        $pdo->query('SELECT id FROM crm_reconciliation_cases LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function phase3_sync_customer(PDO $pdo, int $customerId): ?int
{
    if (!phase3_ready($pdo)) return null;
    $q = $pdo->prepare('SELECT * FROM customers WHERE id=?');
    $q->execute([$customerId]);
    $customer = $q->fetch();
    if (!$customer) return null;
    $now = date('Y-m-d H:i:s');
    $q = $pdo->prepare(
        'INSERT INTO crm_organizations(legacy_customer_id,legal_name,industry,tax_registration_number,lifecycle_stage,requirement,notes,created_by,account_manager_id,team_id,source_updated_at,version,created_at,updated_at) ' .
        'VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE legal_name=VALUES(legal_name),industry=VALUES(industry),tax_registration_number=VALUES(tax_registration_number),' .
        'lifecycle_stage=VALUES(lifecycle_stage),requirement=VALUES(requirement),notes=VALUES(notes),created_by=VALUES(created_by),account_manager_id=VALUES(account_manager_id),' .
        'team_id=VALUES(team_id),source_updated_at=VALUES(source_updated_at),version=VALUES(version),updated_at=VALUES(updated_at)'
    );
    $q->execute([
        $customerId, $customer['company'], $customer['industry'], $customer['trn'], $customer['stage'], $customer['requirement'], $customer['notes'],
        $customer['created_by'], $customer['assigned_to'], $customer['team_id'], $customer['updated_at'], $customer['version'], $now, $now,
    ]);
    $q = $pdo->prepare('SELECT id FROM crm_organizations WHERE legacy_customer_id=?');
    $q->execute([$customerId]);
    $organizationId = (int) $q->fetchColumn();

    $hasContact = trim($customer['contact']) !== '' || trim($customer['email']) !== '' || trim($customer['phone']) !== '' || trim($customer['whatsapp']) !== '';
    if ($hasContact || (int) $pdo->query('SELECT COUNT(*) FROM crm_contacts WHERE organization_id=' . $organizationId . " AND source_key='legacy-primary'")->fetchColumn() > 0) {
        $q = $pdo->prepare(
            "INSERT INTO crm_contacts(organization_id,source_key,full_name,email,phone,whatsapp,is_primary,active,created_by,created_at,updated_at) VALUES(?,'legacy-primary',?,?,?,?,1,1,?,?,?) " .
            'ON DUPLICATE KEY UPDATE version=IF(NOT(full_name<=>VALUES(full_name) AND email<=>VALUES(email) AND phone<=>VALUES(phone) AND whatsapp<=>VALUES(whatsapp)),version+1,version),full_name=VALUES(full_name),email=VALUES(email),phone=VALUES(phone),whatsapp=VALUES(whatsapp),created_by=VALUES(created_by),updated_at=VALUES(updated_at)'
        );
        $q->execute([$organizationId, $customer['contact'], $customer['email'], $customer['phone'], $customer['whatsapp'], $customer['created_by'], $now, $now]);
    }
    $hasLocation = trim($customer['address']) !== '' || trim($customer['emirate']) !== '';
    if ($hasLocation || (int) $pdo->query('SELECT COUNT(*) FROM crm_locations WHERE organization_id=' . $organizationId . " AND source_key='legacy-primary'")->fetchColumn() > 0) {
        $q = $pdo->prepare(
            "INSERT INTO crm_locations(organization_id,source_key,label,address_text,emirate,location_type,is_primary,active,created_by,created_at,updated_at) VALUES(?,'legacy-primary','Primary',?,?,'general',1,1,?,?,?) " .
            'ON DUPLICATE KEY UPDATE version=IF(NOT(address_text<=>VALUES(address_text) AND emirate<=>VALUES(emirate)),version+1,version),address_text=VALUES(address_text),emirate=VALUES(emirate),created_by=VALUES(created_by),updated_at=VALUES(updated_at)'
        );
        $q->execute([$organizationId, $customer['address'], $customer['emirate'], $customer['created_by'], $now, $now]);
    }
    return $organizationId;
}

function phase3_organization(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT o.*,u.display_name account_manager,t.name team_name FROM crm_organizations o LEFT JOIN auth_users u ON u.id=o.account_manager_id LEFT JOIN teams t ON t.id=o.team_id WHERE o.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Organisation not found.');
    }
    return $row;
}

function phase3_opportunity(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT o.*,s.name stage_name,s.is_won,s.is_lost,g.legal_name organization_name,u.display_name assignee_name,t.name team_name FROM sales_opportunities o JOIN sales_opportunity_stages s ON s.id=o.stage_id JOIN crm_organizations g ON g.id=o.organization_id LEFT JOIN auth_users u ON u.id=o.assigned_to LEFT JOIN teams t ON t.id=o.team_id WHERE o.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Opportunity not found.');
    }
    return $row;
}

function phase3_task(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT k.*,g.legal_name organization_name,o.title opportunity_title,u.display_name assignee_name,t.name team_name FROM crm_tasks k LEFT JOIN crm_organizations g ON g.id=k.organization_id LEFT JOIN sales_opportunities o ON o.id=k.opportunity_id LEFT JOIN auth_users u ON u.id=k.assigned_to LEFT JOIN teams t ON t.id=k.team_id WHERE k.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Task not found.');
    }
    return $row;
}

function phase3_interaction(PDO $pdo, int $id): array
{
    $q = $pdo->prepare('SELECT i.*,g.legal_name organization_name,c.full_name contact_name,o.title opportunity_title,u.display_name assignee_name,t.name team_name FROM crm_interactions i JOIN crm_organizations g ON g.id=i.organization_id LEFT JOIN crm_contacts c ON c.id=i.contact_id LEFT JOIN sales_opportunities o ON o.id=i.opportunity_id LEFT JOIN auth_users u ON u.id=i.assigned_to LEFT JOIN teams t ON t.id=i.team_id WHERE i.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Interaction not found.');
    }
    return $row;
}

function phase3_refresh_reconciliation(PDO $pdo): int
{
    if (!phase3_increment2_ready($pdo)) return 0;
    $now = date('Y-m-d H:i:s');
    $pdo->exec('UPDATE crm_reconciliation_cases SET detected_active=0');
    $upsert = $pdo->prepare(
        'INSERT INTO crm_reconciliation_cases(case_key,case_type,subject_type,subject_id,summary,details_json,detected_active,decision_status,decision_note,first_detected_at,last_detected_at,updated_at) ' .
        "VALUES(?,?,?,?,?,?,1,'pending','',?,?,?) ON DUPLICATE KEY UPDATE case_type=VALUES(case_type),subject_type=VALUES(subject_type),subject_id=VALUES(subject_id)," .
        'summary=VALUES(summary),details_json=VALUES(details_json),detected_active=1,last_detected_at=VALUES(last_detected_at),updated_at=VALUES(updated_at)'
    );
    $record = static function (string $key, string $type, string $subjectType, ?int $subjectId, string $summary, array $details) use ($upsert, $now): void {
        $upsert->execute([$key, $type, $subjectType, $subjectId, $summary, json_encode($details, JSON_THROW_ON_ERROR), $now, $now, $now]);
    };

    foreach ($pdo->query("SELECT LOWER(TRIM(company)) normalized_company,COUNT(*) records,GROUP_CONCAT(id ORDER BY id) ids,MIN(company) display_name FROM customers GROUP BY LOWER(TRIM(company)) HAVING COUNT(*)>1")->fetchAll() as $row) {
        $record('duplicate-company:' . substr(hash('sha256', $row['normalized_company']), 0, 40), 'duplicate_company', 'customer_group', null, 'Possible duplicate customer company: ' . $row['display_name'], ['normalized_company'=>$row['normalized_company'],'record_count'=>(int)$row['records'],'customer_ids'=>array_map('intval', explode(',', $row['ids']))]);
    }
    $candidate = $pdo->prepare('SELECT id,company FROM customers WHERE LOWER(TRIM(company))=LOWER(TRIM(?)) ORDER BY id');
    foreach ($pdo->query('SELECT id,number,customer FROM quotations WHERE customer_id IS NULL ORDER BY id')->fetchAll() as $row) {
        $candidate->execute([$row['customer']]);$matches=$candidate->fetchAll();
        $record('unlinked-quotation:' . $row['id'], 'unlinked_quotation', 'quotation', (int)$row['id'], 'Quotation ' . $row['number'] . ' is not linked to a customer.', ['quotation_number'=>$row['number'],'snapshot_customer'=>$row['customer'],'exact_customer_matches'=>$matches]);
    }
    foreach ($pdo->query('SELECT id,company,contact,call_date,outcome FROM call_reports WHERE customer_id IS NULL AND vendor_id IS NULL ORDER BY id')->fetchAll() as $row) {
        $record('unlinked-call:' . $row['id'], 'unlinked_call', 'call_report', (int)$row['id'], 'Activity #' . $row['id'] . ' is not linked to a customer or vendor.', $row);
    }
    foreach ($pdo->query('SELECT q.id,q.number,q.customer snapshot_customer,q.customer_id,c.company linked_company FROM quotations q JOIN customers c ON c.id=q.customer_id WHERE LOWER(TRIM(q.customer))<>LOWER(TRIM(c.company)) ORDER BY q.id')->fetchAll() as $row) {
        $record('quotation-name-mismatch:' . $row['id'], 'quotation_name_mismatch', 'quotation', (int)$row['id'], 'Quotation ' . $row['number'] . ' snapshot name differs from its linked customer.', $row);
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM crm_reconciliation_cases WHERE detected_active=1')->fetchColumn();
}

function phase3_assignment_options(PDO $pdo): array
{
    return [
        'users' => $pdo->query('SELECT id,display_name FROM auth_users WHERE active=1 ORDER BY display_name')->fetchAll(),
        'teams' => $pdo->query('SELECT id,name FROM teams WHERE active=1 ORDER BY name')->fetchAll(),
    ];
}

function phase3_validate_assignment(PDO $pdo, ?int $userId, ?int $teamId): void
{
    if ($userId !== null) {
        $q = $pdo->prepare('SELECT COUNT(*) FROM auth_users WHERE id=? AND active=1');
        $q->execute([$userId]);
        if (!(int) $q->fetchColumn()) throw new Exception('The selected assignee is unavailable.');
    }
    if ($teamId !== null) {
        $q = $pdo->prepare('SELECT COUNT(*) FROM teams WHERE id=? AND active=1');
        $q->execute([$teamId]);
        if (!(int) $q->fetchColumn()) throw new Exception('The selected team is unavailable.');
    }
}
