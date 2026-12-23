<?php

declare(strict_types=1);

final class Reconciler
{
    public static function run(PDO $pdo): array
    {
        $tables = [
            'quotations', 'quotation_revisions', 'customers', 'vendors', 'vendor_quotes',
            'vendor_payments', 'call_reports', 'auth_users', 'activity_log', 'schema_migrations',
        ];
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        }
        foreach (['crm_organizations','crm_contacts','crm_locations','crm_interactions','crm_reconciliation_cases','sales_opportunities','crm_tasks'] as $table) {
            if (self::tableExists($pdo, $table)) $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        }

        $quotationChecks = self::checkDocuments($pdo, 'quotations');
        $vendorChecks = self::checkDocuments($pdo, 'vendor_quotes');
        $revisionChecks = self::checkRevisions($pdo);
        $relationships = self::checkRelationships($pdo);
        $links = self::checkCustomerLinks($pdo);
        $references = self::checkReferences($pdo);
        $payments = self::checkPayments($pdo);
        $phase3 = self::checkPhase3($pdo);

        $increment2 = self::tableExists($pdo, 'crm_interactions') && self::tableExists($pdo, 'crm_reconciliation_cases');
        return [
            'generated_at' => date(DATE_ATOM),
            'database' => (string) $pdo->query('SELECT DATABASE()')->fetchColumn(),
            'record_counts' => $counts,
            'customer_quotations' => $quotationChecks,
            'supplier_quotations' => $vendorChecks,
            'revision_history' => $revisionChecks,
            'relationships' => $relationships,
            'customer_link_reconciliation' => $links,
            'document_references' => $references,
            'vendor_payments' => $payments,
            'phase3_crm_reconciliation' => $phase3,
        ];
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $q->execute([$table]);
        return (int) $q->fetchColumn() > 0;
    }

    private static function checkPhase3(PDO $pdo): array
    {
        if (!self::tableExists($pdo, 'crm_organizations')) return ['available' => false];
        $mismatches = $pdo->query(
            "SELECT c.id FROM customers c JOIN crm_organizations o ON o.legacy_customer_id=c.id " .
            "WHERE NOT(o.legal_name<=>c.company AND o.industry<=>c.industry AND o.tax_registration_number<=>c.trn " .
            "AND o.lifecycle_stage<=>c.stage AND o.requirement<=>c.requirement AND o.notes<=>c.notes " .
            "AND o.created_by<=>c.created_by AND o.account_manager_id<=>c.assigned_to AND o.team_id<=>c.team_id AND o.version<=>c.version) ORDER BY c.id"
        )->fetchAll(PDO::FETCH_COLUMN);
        $increment2 = self::tableExists($pdo, 'crm_interactions') && self::tableExists($pdo, 'crm_reconciliation_cases');
        return [
            'available' => true,
            'legacy_customers' => (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
            'mapped_legacy_organizations' => (int) $pdo->query('SELECT COUNT(*) FROM crm_organizations WHERE legacy_customer_id IS NOT NULL')->fetchColumn(),
            'unmapped_customer_ids' => array_map('intval', $pdo->query('SELECT c.id FROM customers c LEFT JOIN crm_organizations o ON o.legacy_customer_id=c.id WHERE o.id IS NULL ORDER BY c.id')->fetchAll(PDO::FETCH_COLUMN)),
            'source_projection_mismatch_ids' => array_map('intval', $mismatches),
            'native_phase3_organizations' => (int) $pdo->query('SELECT COUNT(*) FROM crm_organizations WHERE legacy_customer_id IS NULL')->fetchColumn(),
            'opportunities' => (int) $pdo->query('SELECT COUNT(*) FROM sales_opportunities')->fetchColumn(),
            'tasks' => (int) $pdo->query('SELECT COUNT(*) FROM crm_tasks')->fetchColumn(),
            'increment2_available' => $increment2,
            'interactions' => $increment2 ? (int) $pdo->query('SELECT COUNT(*) FROM crm_interactions')->fetchColumn() : null,
            'active_reconciliation_cases' => $increment2 ? (int) $pdo->query('SELECT COUNT(*) FROM crm_reconciliation_cases WHERE detected_active=1')->fetchColumn() : null,
            'pending_reconciliation_cases' => $increment2 ? (int) $pdo->query("SELECT COUNT(*) FROM crm_reconciliation_cases WHERE detected_active=1 AND decision_status='pending'")->fetchColumn() : null,
        ];
    }

    private static function checkDocuments(PDO $pdo, string $table): array
    {
        $rows = $pdo->query("SELECT id,number,total,payload FROM `{$table}` ORDER BY id")->fetchAll();
        $invalidJson = [];
        $totalMismatches = [];
        $totalsByCurrency = [];
        $unknownCostDocuments = [];

        foreach ($rows as $row) {
            $payload = json_decode($row['payload'], true);
            if (!is_array($payload)) {
                $invalidJson[] = (int) $row['id'];
                continue;
            }
            $calculated = self::calculateTotal($payload);
            if ($calculated === null || abs($calculated - (float) $row['total']) > 0.009) {
                $totalMismatches[] = [
                    'id' => (int) $row['id'],
                    'number' => $row['number'],
                    'stored' => number_format((float) $row['total'], 2, '.', ''),
                    'calculated' => $calculated === null ? null : number_format($calculated, 2, '.', ''),
                ];
            }
            $currency = (string) ($payload['currency'] ?? 'UNKNOWN');
            $totalsByCurrency[$currency] = ($totalsByCurrency[$currency] ?? 0.0) + (float) $row['total'];
            if ($table === 'quotations') {
                foreach (($payload['items'] ?? []) as $item) {
                    if (!array_key_exists('cost', $item) || $item['cost'] === null || $item['cost'] === '') {
                        $unknownCostDocuments[] = (int) $row['id'];
                        break;
                    }
                }
            }
        }
        foreach ($totalsByCurrency as $currency => $total) {
            $totalsByCurrency[$currency] = number_format($total, 2, '.', '');
        }

        return [
            'invalid_json_ids' => $invalidJson,
            'total_mismatches' => $totalMismatches,
            'stored_totals_by_currency' => $totalsByCurrency,
            'documents_with_unknown_item_costs' => array_values(array_unique($unknownCostDocuments)),
        ];
    }

    private static function checkRevisions(PDO $pdo): array
    {
        $summary = $pdo->query(
            'SELECT q.id,q.number,q.revision_no,COUNT(r.id) AS revision_count,' .
            'MIN(r.revision_no) AS first_revision,MAX(r.revision_no) AS last_revision,' .
            'COUNT(DISTINCT r.revision_no) AS distinct_revisions ' .
            'FROM quotations q LEFT JOIN quotation_revisions r ON r.quote_id=q.id ' .
            'GROUP BY q.id,q.number,q.revision_no ORDER BY q.id'
        )->fetchAll();
        $sequenceIssues = [];
        foreach ($summary as $row) {
            $count = (int) $row['revision_count'];
            $first = $row['first_revision'] === null ? null : (int) $row['first_revision'];
            $last = $row['last_revision'] === null ? null : (int) $row['last_revision'];
            $continuous = $count > 0 && $first === 1 && $count === (int) $row['distinct_revisions'] && $count === $last;
            if (!$continuous || $last !== (int) $row['revision_no']) {
                $sequenceIssues[] = [
                    'id' => (int) $row['id'],
                    'number' => $row['number'],
                    'current_revision' => (int) $row['revision_no'],
                    'count' => $count,
                    'first' => $first,
                    'last' => $last,
                ];
            }
        }

        $latestSnapshotMismatches = [];
        $rows = $pdo->query(
            'SELECT q.id,q.number,q.payload AS current_payload,r.payload AS revision_payload ' .
            'FROM quotations q LEFT JOIN quotation_revisions r ' .
            'ON r.quote_id=q.id AND r.revision_no=q.revision_no ORDER BY q.id'
        )->fetchAll();
        foreach ($rows as $row) {
            if ($row['revision_payload'] === null || !self::jsonEquivalent($row['current_payload'], $row['revision_payload'])) {
                $latestSnapshotMismatches[] = ['id' => (int) $row['id'], 'number' => $row['number']];
            }
        }

        $invalidJson = [];
        $totalMismatches = [];
        foreach ($pdo->query('SELECT id,quote_id,revision_no,total,payload FROM quotation_revisions ORDER BY id')->fetchAll() as $row) {
            $payload = json_decode($row['payload'], true);
            if (!is_array($payload)) {
                $invalidJson[] = (int) $row['id'];
                continue;
            }
            $calculated = self::calculateTotal($payload);
            if ($calculated === null || abs($calculated - (float) $row['total']) > 0.009) {
                $totalMismatches[] = [
                    'id' => (int) $row['id'],
                    'quote_id' => (int) $row['quote_id'],
                    'revision_no' => (int) $row['revision_no'],
                ];
            }
        }

        return [
            'sequence_issues' => $sequenceIssues,
            'latest_snapshot_mismatches' => $latestSnapshotMismatches,
            'invalid_json_ids' => $invalidJson,
            'total_mismatches' => $totalMismatches,
        ];
    }

    private static function checkRelationships(PDO $pdo): array
    {
        $queries = [
            'quotations_missing_customer' => 'SELECT COUNT(*) FROM quotations q LEFT JOIN customers c ON c.id=q.customer_id WHERE q.customer_id IS NOT NULL AND c.id IS NULL',
            'quotations_missing_creator' => 'SELECT COUNT(*) FROM quotations q LEFT JOIN auth_users u ON u.id=q.created_by WHERE q.created_by IS NOT NULL AND u.id IS NULL',
            'revisions_missing_quotation' => 'SELECT COUNT(*) FROM quotation_revisions r LEFT JOIN quotations q ON q.id=r.quote_id WHERE q.id IS NULL',
            'revisions_missing_actor' => 'SELECT COUNT(*) FROM quotation_revisions r LEFT JOIN auth_users u ON u.id=r.actor_id WHERE r.actor_id IS NOT NULL AND u.id IS NULL',
            'customers_missing_creator' => 'SELECT COUNT(*) FROM customers c LEFT JOIN auth_users u ON u.id=c.created_by WHERE u.id IS NULL',
            'supplier_quotes_missing_vendor' => 'SELECT COUNT(*) FROM vendor_quotes q LEFT JOIN vendors v ON v.id=q.vendor_id WHERE v.id IS NULL',
            'supplier_quotes_missing_creator' => 'SELECT COUNT(*) FROM vendor_quotes q LEFT JOIN auth_users u ON u.id=q.created_by WHERE q.created_by IS NOT NULL AND u.id IS NULL',
            'payments_missing_supplier_quote' => 'SELECT COUNT(*) FROM vendor_payments p LEFT JOIN vendor_quotes q ON q.id=p.quote_id WHERE q.id IS NULL',
            'calls_missing_customer' => 'SELECT COUNT(*) FROM call_reports r LEFT JOIN customers c ON c.id=r.customer_id WHERE r.customer_id IS NOT NULL AND c.id IS NULL',
            'calls_missing_vendor' => 'SELECT COUNT(*) FROM call_reports r LEFT JOIN vendors v ON v.id=r.vendor_id WHERE r.vendor_id IS NOT NULL AND v.id IS NULL',
            'calls_missing_creator' => 'SELECT COUNT(*) FROM call_reports r LEFT JOIN auth_users u ON u.id=r.created_by WHERE r.created_by IS NOT NULL AND u.id IS NULL',
            'activity_missing_actor' => 'SELECT COUNT(*) FROM activity_log a LEFT JOIN auth_users u ON u.id=a.actor_id WHERE a.actor_id IS NOT NULL AND u.id IS NULL',
        ];
        $result = [];
        foreach ($queries as $name => $query) {
            $result[$name] = (int) $pdo->query($query)->fetchColumn();
        }
        return $result;
    }

    private static function checkCustomerLinks(PDO $pdo): array
    {
        $duplicateCompanies = $pdo->query(
            "SELECT LOWER(TRIM(company)) AS normalized_company,COUNT(*) AS records " .
            "FROM customers GROUP BY LOWER(TRIM(company)) HAVING COUNT(*)>1 ORDER BY records DESC,normalized_company"
        )->fetchAll();
        $unlinkedQuotations = (int) $pdo->query('SELECT COUNT(*) FROM quotations WHERE customer_id IS NULL')->fetchColumn();
        $unlinkedCalls = (int) $pdo->query('SELECT COUNT(*) FROM call_reports WHERE customer_id IS NULL AND vendor_id IS NULL')->fetchColumn();
        $linkedNameMismatches = (int) $pdo->query(
            'SELECT COUNT(*) FROM quotations q JOIN customers c ON c.id=q.customer_id ' .
            'WHERE LOWER(TRIM(q.customer))<>LOWER(TRIM(c.company))'
        )->fetchColumn();

        $candidateCounts = ['no_exact_match' => 0, 'one_exact_match' => 0, 'ambiguous_exact_match' => 0];
        $unlinkedQuotationDetails = [];
        $candidate = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE LOWER(TRIM(company))=LOWER(TRIM(?))');
        foreach ($pdo->query('SELECT id,number,customer FROM quotations WHERE customer_id IS NULL ORDER BY id')->fetchAll() as $row) {
            $candidate->execute([$row['customer']]);
            $count = (int) $candidate->fetchColumn();
            $candidateCounts[$count === 0 ? 'no_exact_match' : ($count === 1 ? 'one_exact_match' : 'ambiguous_exact_match')]++;
            $unlinkedQuotationDetails[] = [
                'id' => (int) $row['id'],
                'number' => $row['number'],
                'exact_customer_matches' => $count,
            ];
        }

        $unlinkedCallIds = array_map(
            'intval',
            $pdo->query('SELECT id FROM call_reports WHERE customer_id IS NULL AND vendor_id IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
        );
        $linkedNameMismatchDetails = $pdo->query(
            'SELECT q.id,q.number,q.customer_id FROM quotations q JOIN customers c ON c.id=q.customer_id ' .
            'WHERE LOWER(TRIM(q.customer))<>LOWER(TRIM(c.company)) ORDER BY q.id'
        )->fetchAll();
        foreach ($linkedNameMismatchDetails as &$detail) {
            $detail['id'] = (int) $detail['id'];
            $detail['customer_id'] = (int) $detail['customer_id'];
        }
        unset($detail);

        return [
            'duplicate_customer_company_groups' => $duplicateCompanies,
            'unlinked_quotations' => $unlinkedQuotations,
            'unlinked_calls_without_vendor' => $unlinkedCalls,
            'linked_quotation_name_mismatches' => $linkedNameMismatches,
            'unlinked_quotation_exact_match_candidates' => $candidateCounts,
            'unlinked_quotation_details' => $unlinkedQuotationDetails,
            'unlinked_call_ids' => $unlinkedCallIds,
            'linked_quotation_name_mismatch_details' => $linkedNameMismatchDetails,
        ];
    }

    private static function checkReferences(PDO $pdo): array
    {
        return [
            'duplicate_customer_quotation_numbers' => $pdo->query(
                'SELECT number,COUNT(*) AS records FROM quotations GROUP BY number HAVING COUNT(*)>1'
            )->fetchAll(),
            'duplicate_nonblank_customer_references' => $pdo->query(
                "SELECT reference,COUNT(*) AS records FROM quotations WHERE TRIM(reference)<>'' " .
                'GROUP BY reference HAVING COUNT(*)>1 ORDER BY records DESC,reference'
            )->fetchAll(),
            'duplicate_supplier_numbers_per_vendor' => $pdo->query(
                'SELECT vendor_id,number,COUNT(*) AS records FROM vendor_quotes ' .
                'GROUP BY vendor_id,number HAVING COUNT(*)>1'
            )->fetchAll(),
        ];
    }

    private static function checkPayments(PDO $pdo): array
    {
        $overAllocations = [];
        $paymentsOnUnordered = [];
        $rows = $pdo->query(
            'SELECT q.id,q.number,q.status,q.payload,p.stage,SUM(p.amount) AS paid ' .
            'FROM vendor_quotes q JOIN vendor_payments p ON p.quote_id=q.id AND p.voided=0 ' .
            'GROUP BY q.id,q.number,q.status,q.payload,p.stage ORDER BY q.id,p.stage'
        )->fetchAll();
        foreach ($rows as $row) {
            $payload = json_decode($row['payload'], true);
            if (!is_array($payload)) {
                continue;
            }
            $total = (float) ($payload['total'] ?? 0);
            $advancePercent = (float) ($payload['terms']['advance'] ?? 0);
            $advance = round($total * $advancePercent / 100, 2);
            $limit = $row['stage'] === 'advance' ? $advance : round($total - $advance, 2);
            if ((float) $row['paid'] > $limit + 0.005) {
                $overAllocations[] = [
                    'quote_id' => (int) $row['id'],
                    'number' => $row['number'],
                    'stage' => $row['stage'],
                    'paid' => number_format((float) $row['paid'], 2, '.', ''),
                    'scheduled' => number_format($limit, 2, '.', ''),
                ];
            }
            if ($row['status'] !== 'Ordered') {
                $paymentsOnUnordered[] = (int) $row['id'];
            }
        }
        return [
            'active_payment_records' => (int) $pdo->query('SELECT COUNT(*) FROM vendor_payments WHERE voided=0')->fetchColumn(),
            'voided_payment_records' => (int) $pdo->query('SELECT COUNT(*) FROM vendor_payments WHERE voided=1')->fetchColumn(),
            'over_allocations' => $overAllocations,
            'supplier_quotes_with_payments_but_not_ordered' => array_values(array_unique($paymentsOnUnordered)),
            'future_dated_active_payments' => (int) $pdo->query('SELECT COUNT(*) FROM vendor_payments WHERE voided=0 AND paid_date>CURRENT_DATE')->fetchColumn(),
        ];
    }

    private static function calculateTotal(array $payload): ?float
    {
        if (!isset($payload['items']) || !is_array($payload['items'])) {
            return null;
        }
        $subtotal = 0.0;
        foreach ($payload['items'] as $item) {
            if (!is_numeric($item['qty'] ?? null) || !is_numeric($item['price'] ?? null)) {
                return null;
            }
            $subtotal += round((float) $item['qty'] * (float) $item['price'], 2);
        }
        $discount = (float) ($payload['discount'] ?? 0);
        $vat = (float) ($payload['vat'] ?? 0);
        $net = round(max(0, $subtotal - $discount), 2);
        $tax = round($net * $vat / 100, 2);
        return round($net + $tax, 2);
    }

    private static function jsonEquivalent(string $left, string $right): bool
    {
        $leftValue = json_decode($left, true);
        $rightValue = json_decode($right, true);
        return is_array($leftValue) && is_array($rightValue) && $leftValue == $rightValue;
    }
}
