<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Finance/Decimal.php';
require_once __DIR__.'/../app/Finance/FinancePolicyService.php';
$config=require __DIR__.'/../config.php';$pdo=Database::connect($config);$fail=[];
$assert=static function(bool $ok,string $message)use(&$fail){echo($ok?'[PASS] ':'[FAIL] ').$message.PHP_EOL;if(!$ok)$fail[]=$message;};
$assert((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261218_009_finance_foundation'")->fetchColumn()===1,'Increment 1 migration is recorded once');
foreach(['finance_currencies','finance_exchange_rates','finance_tax_codes','finance_policy_events'] as $table){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);$assert((int)$q->fetchColumn()===1,$table.' exists');}
$assert((int)$pdo->query("SELECT COUNT(*) FROM finance_currencies WHERE code IN ('AED','USD','EUR','GBP')")->fetchColumn()===4,'approved currency master values are present');
$assert((int)$pdo->query("SELECT COUNT(*) FROM finance_currencies WHERE is_base=1 AND code='AED'")->fetchColumn()===1,'AED is the single approved base currency');
$assert((int)$pdo->query("SELECT COUNT(*) FROM finance_tax_codes WHERE code IN ('VAT5','ZERO','EXEMPT','OUT')")->fetchColumn()===4,'approved UAE VAT treatments are present');
$assert((int)$pdo->query('SELECT COUNT(*) FROM finance_exchange_rates')->fetchColumn()===0,'migration fabricates no exchange rates');
$assert((int)$pdo->query("SELECT COUNT(*) FROM roles WHERE role_key='accountant' AND active=1")->fetchColumn()===1,'Accountant role is available');
$foundation="'finance.settings.view','finance.settings.manage','finance.rates.approve','finance.audit.view'";
$assert((int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE permission_key IN ({$foundation})")->fetchColumn()===4,'finance foundation permissions are registered');
$assert((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.role_key='accountant' AND p.permission_key IN ({$foundation}) AND rp.visibility_scope='all'")->fetchColumn()===4,'Accountant receives controlled finance permissions');
$assert(Decimal::add('999999999999.99','0.01',2)==='1000000000000.00','large money addition is exact');
$assert(Decimal::multiply('19.995','3',2)==='59.99','multiplication uses half-up monetary rounding');
$assert(Decimal::divide('1','8',2)==='0.13','division uses half-up monetary rounding');
$assert(Decimal::subtract('0.00','0.01',2)==='-0.01','negative decimal subtraction is exact');
$assert(FinancePolicyService::calculateTax('99.99','5.000000')==='5.00','VAT calculation rounds exactly to two decimals');
$pdo->beginTransaction();
try{$now=date('Y-m-d H:i:s');$admin=(int)$pdo->query("SELECT u.id FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.role_key='admin' AND u.active=1 ORDER BY u.id LIMIT 1")->fetchColumn();$pdo->commit();
    $id=FinancePolicyService::createExchangeRate($pdo,['base_currency'=>'AED','quote_currency'=>'USD','rate'=>'0.2722945000','effective_date'=>'2026-12-17','source_note'=>'Test-only approved source'],$admin);
    $draft=$pdo->query('SELECT * FROM finance_exchange_rates WHERE id='.$id)->fetch();$assert($draft&&$draft['status']==='Draft'&&$draft['rate']==='0.2722945000','new exchange rate starts in Draft with exact precision');
    FinancePolicyService::approveExchangeRate($pdo,$id,$admin);$approved=$pdo->query('SELECT * FROM finance_exchange_rates WHERE id='.$id)->fetch();$assert($approved['status']==='Approved'&&$approved['approved_by']==$admin,'authorized approval locks the rate for use');
    $assert(FinancePolicyService::rateFor($pdo,'AED','USD','2026-12-17')==='0.2722945000','dated lookup returns only the approved rate');
    $assert((int)$pdo->query("SELECT COUNT(*) FROM finance_policy_events WHERE entity_type='exchange_rate' AND entity_key=".$pdo->quote((string)$id))->fetchColumn()===2,'creation and approval write immutable policy events');
    $pdo->prepare('DELETE FROM finance_policy_events WHERE entity_type=? AND entity_key=?')->execute(['exchange_rate',(string)$id]);$pdo->prepare('DELETE FROM finance_exchange_rates WHERE id=?')->execute([$id]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$assert((int)$pdo->query('SELECT COUNT(*) FROM finance_exchange_rates')->fetchColumn()===0,'test leaves no exchange-rate residue');
if($fail){fwrite(STDERR,count($fail)." Phase 4 increment 1 test(s) failed.\n");exit(1);}echo"All Phase 4 increment 1 checks passed.\n";
