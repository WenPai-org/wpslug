<?php

declare(strict_types=1);

const ABSPATH = __DIR__ . '/';
const WPSLUG_PLUGIN_DIR = __DIR__ . '/../../';

require __DIR__ . '/suites/bootstrap.php';
require __DIR__ . '/suites/core-and-updater.php';
require __DIR__ . '/suites/kit-settings-and-actions.php';
require __DIR__ . '/suites/kit-tabs-and-editor.php';
require __DIR__ . '/../unit-uninstall.php';
require __DIR__ . '/../unit-i18n-pot.php';

echo "PASS: {$tests} assertions\n";
