<?php
require __DIR__.'/lib.php';

$id = filter_var($_GET['revision'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id) {
    http_response_code(404);
    exit;
}
session_write_close();
$profile = CompanyProfile::revision(connection(),$id,true);
if (!$profile || !$profile['logo_data'] || !in_array($profile['logo_mime'],['image/png','image/jpeg'],true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: '.$profile['logo_mime']);
header('Content-Length: '.strlen($profile['logo_data']));
header('Cache-Control: private, max-age=86400, immutable');
echo $profile['logo_data'];
