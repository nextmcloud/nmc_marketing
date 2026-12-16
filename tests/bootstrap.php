<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: T-Systems International
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

$loader = require dirname(__DIR__) . '/vendor/autoload.php';

$serverRoot = getenv('NEXTCLOUD_ROOT') ?: dirname(__DIR__, 3);

if (!is_dir($serverRoot . '/lib/public')
	|| !is_dir($serverRoot . '/lib/private')) {
	throw new RuntimeException(
		'Nextcloud server installation not found. '
		. 'Please configure NEXTCLOUD_ROOT.',
	);
}

$loader->addPsr4(
	'OCP\\',
	$serverRoot . '/lib/public/',
);

$loader->addPsr4(
	'OC\\',
	$serverRoot . '/lib/private/',
);
