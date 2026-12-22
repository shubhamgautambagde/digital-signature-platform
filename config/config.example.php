<?php
// Copy to config.php and fill in. config.php must never be committed/shared.
return [
  'app_name' => 'SignTrail', // placeholder brand — rename
  'driver' => 'mysql',
  'db_host' => '127.0.0.1', 'db_port' => 3306,
  'db_name' => '', 'db_user' => '', 'db_pass' => '',
  'demo_mode' => false,
  'base_url' => '', // e.g. https://example.com (used for invite links)
  'mail_from' => '', // email NOT connected in this build
  'esign_provider' => '', // licensed DSC/Aadhaar eSign provider NOT connected
];
