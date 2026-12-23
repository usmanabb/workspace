<?php

declare(strict_types=1);

return [
    'description' => 'Add non-destructive indexes for existing ownership, relationship and reporting queries.',
    'up' => static function (PDO $pdo): void {
        $indexes = [
            ['customers', 'idx_customers_created_by', ['created_by']],
            ['customers', 'idx_customers_stage_company', ['stage', 'company']],
            ['quotations', 'idx_quotations_customer_id', ['customer_id']],
            ['quotations', 'idx_quotations_created_by', ['created_by']],
            ['quotations', 'idx_quotations_status_date', ['status', 'quote_date']],
            ['quotation_revisions', 'idx_revisions_actor_id', ['actor_id']],
            ['call_reports', 'idx_calls_customer_id', ['customer_id']],
            ['call_reports', 'idx_calls_created_by', ['created_by']],
            ['call_reports', 'idx_calls_date_outcome', ['call_date', 'outcome']],
            ['vendor_quotes', 'idx_vendor_quotes_created_by', ['created_by']],
            ['vendor_quotes', 'idx_vendor_quotes_status_date', ['status', 'quote_date']],
            ['vendor_payments', 'idx_vendor_payments_date', ['paid_date']],
            ['activity_log', 'idx_activity_actor_time', ['actor_id', 'recorded_at']],
        ];
        foreach ($indexes as [$table, $name, $columns]) {
            MigrationRunner::addIndex($pdo, $table, $name, $columns);
        }
    },
    'down' => static function (PDO $pdo): void {
        $indexes = [
            ['activity_log', 'idx_activity_actor_time'],
            ['vendor_payments', 'idx_vendor_payments_date'],
            ['vendor_quotes', 'idx_vendor_quotes_status_date'],
            ['vendor_quotes', 'idx_vendor_quotes_created_by'],
            ['call_reports', 'idx_calls_date_outcome'],
            ['call_reports', 'idx_calls_created_by'],
            ['call_reports', 'idx_calls_customer_id'],
            ['quotation_revisions', 'idx_revisions_actor_id'],
            ['quotations', 'idx_quotations_status_date'],
            ['quotations', 'idx_quotations_created_by'],
            ['quotations', 'idx_quotations_customer_id'],
            ['customers', 'idx_customers_stage_company'],
            ['customers', 'idx_customers_created_by'],
        ];
        foreach ($indexes as [$table, $name]) {
            MigrationRunner::dropIndex($pdo, $table, $name);
        }
    },
];
