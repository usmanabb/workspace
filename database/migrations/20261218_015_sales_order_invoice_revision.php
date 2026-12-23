<?php
declare(strict_types=1);
return [
    'description'=>'Expose the immutable sales-order commercial revision used by customer invoice snapshots.',
    'up'=>static function(PDO $pdo):void{
        $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='sales_orders' AND column_name='revision_no'")->fetchColumn();if(!$exists)$pdo->exec('ALTER TABLE sales_orders ADD COLUMN revision_no INT NOT NULL DEFAULT 1 AFTER replaces_order_id');
    },
    'down'=>static function(PDO $pdo):void{
        $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='sales_orders' AND column_name='revision_no'")->fetchColumn();if($exists)$pdo->exec('ALTER TABLE sales_orders DROP COLUMN revision_no');
    },
];
