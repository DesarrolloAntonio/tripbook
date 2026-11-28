<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\FileDownloader;
use OCA\Tripbook\Tests\Unit\Service\BrokenStream;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

final class FileDownloaderTest extends TestCase {
	public function testABodyCutOffMidDownloadIsAnUpstreamFailure(): void {
		stream_wrapper_register(BrokenStream::PROTOCOL, BrokenStream::class);
		try {
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn(200);
			$response->method('getHeader')->willReturn('');
			$response->method('getBody')->willReturn(fopen(BrokenStream::PROTOCOL . '://body', 'rb'));
			$client = $this->createMock(IClient::class);
			$client->method('get')->willReturn($response);
			$clients = $this->createMock(IClientService::class);
			$clients->method('newClient')->willReturn($client);

			$this->expectException(UpstreamFailed::class);
			(new FileDownloader($clients, $this->createMock(IAppManager::class)))->download('https://upload.wikimedia.org/a.jpg', 100);
		} finally {
			stream_wrapper_unregister(BrokenStream::PROTOCOL);
		}
	}
}
