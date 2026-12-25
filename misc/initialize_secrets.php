<?php
use service\Utility\InstallationSecrets;

require_once __DIR__ . '/../application/libraries/service/Utility/InstallationSecrets.php';

$path = __DIR__ . '/../env.yaml';
$file = fopen($path, 'r+');
if (!$file || !flock($file, LOCK_EX)) {
    exit(1);
}
$source = stream_get_contents($file);
$yaml = InstallationSecrets::initialize($source);
$env = yaml_parse($yaml);
if (!is_array($env) || !InstallationSecrets::valid($env)) {
    fwrite(STDERR, "Configure distinct random session.key and gateway.token values of at least 32 characters in env.yaml.\n");
    exit(1);
}
if ($source !== $yaml && (!rewind($file) || fwrite($file, $yaml) !== strlen($yaml)
    || !ftruncate($file, strlen($yaml)) || !fflush($file))) {
    exit(1);
}
fclose($file);
