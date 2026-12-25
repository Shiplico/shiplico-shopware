<?php

declare(strict_types=1);

use Shopware\Core\TestBootstrapper;

// The plugin is in custom/plugins of a Shopware project.
$projectDir = $_SERVER['PROJECT_ROOT'] ?? \dirname(__DIR__, 4);
require $projectDir . '/vendor/autoload.php';

return (new TestBootstrapper())
    ->setProjectDir($projectDir)
    ->setForceInstallPlugins(true)
    ->addCallingPlugin()
    ->bootstrap()
    ->getClassLoader();
