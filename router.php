<?php
// Router for php -S; never expose private project files.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'/');
if (preg_match('~(?:^|/)(?:\.[^/]+|cli|database|tests|vendor)(?:/|$)|(?:hotel-secrets[^/]*|composer\.(?:json|lock)|Dockerfile|compose\.yaml|[^/]+\.(?:sql|md))$~i',$path)) {
    http_response_code(404); exit('Not found');
}
return false;
