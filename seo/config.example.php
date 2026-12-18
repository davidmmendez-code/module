<?php
// Copy this file to config.php and edit it. config.php is ignored by git.
return [
    // Required when the panel is reachable from the internet. Pick a long password.
    'SEO_PASSWORD' => '',
    // Alternative: store only a hash. Create one with: php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), "\n";'
    'SEO_PASSWORD_HASH' => '',
    // Maximum pages per site that a project may request (default 500).
    'SEO_MAX_PAGES_LIMIT' => '500',
    // Where the database and reports are stored. Must be writable and outside the web root.
    // 'SEO_DATA_DIR' => '/var/seo-data',
];
