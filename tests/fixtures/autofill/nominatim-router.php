<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

// Router of the stub Nominatim server of the autofill job tests (php -S). The first word of the
// search picks the answer, so a test chooses how the "service" behaves through its query.

$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($path !== '/search') {
	http_response_code(404);
	return;
}
$firstWord = strtok(strtolower((string)($_GET['q'] ?? '')), ' ');

switch ($firstWord) {
	case 'down':
		http_response_code(503);
		echo 'Service Unavailable';
		break;
	case 'garbage':
		header('Content-Type: text/html');
		echo '<html>not json</html>';
		break;
	case 'empty':
		header('Content-Type: application/json');
		echo '[]';
		break;
	case 'badcoords':
		header('Content-Type: application/json');
		echo json_encode([['lat' => '95.0', 'lon' => '2.29', 'display_name' => 'Nowhere']], JSON_THROW_ON_ERROR);
		break;
	default:
		header('Content-Type: application/json');
		echo json_encode([[
			'lat' => '48.8582599',
			'lon' => '2.2945006',
			'display_name' => 'Eiffel Tower, Paris, France',
		]], JSON_THROW_ON_ERROR);
}
