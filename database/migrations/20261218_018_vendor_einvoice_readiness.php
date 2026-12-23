<?php
declare(strict_types=1);
return [
    'description'=>'Add optional UAE eInvoicing readiness identifiers without transmission or compliance claims.',
    'up'=>static function(PDO $pdo):void{
        $columns=[];foreach($pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='vendor_bills'")->fetchAll(PDO::FETCH_COLUMN) as $c)$columns[$c]=true;
        if(!isset($columns['einvoice_uuid']))$pdo->exec("ALTER TABLE vendor_bills ADD COLUMN einvoice_uuid VARCHAR(200) NOT NULL DEFAULT '' AFTER supplier_invoice_number, ADD COLUMN supplier_einvoice_endpoint VARCHAR(255) NOT NULL DEFAULT '' AFTER einvoice_uuid, ADD COLUMN structured_document_reference VARCHAR(255) NOT NULL DEFAULT '' AFTER supplier_einvoice_endpoint");
    },
    'down'=>static function(PDO $pdo):void{
        $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='vendor_bills' AND column_name='einvoice_uuid'")->fetchColumn();if($exists)$pdo->exec('ALTER TABLE vendor_bills DROP COLUMN structured_document_reference, DROP COLUMN supplier_einvoice_endpoint, DROP COLUMN einvoice_uuid');
    },
];
