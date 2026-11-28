<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Autofill;

/**
 * A Nominatim server on a free local port (PHP's built-in web server running
 * tests/fixtures/autofill/nominatim-router.php), for as long as the test class needs it.
 */
final class NominatimStub {
	private const float START_TIMEOUT_SECONDS = 15.0;
	private const int POLL_MICROSECONDS = 100_000;

	/** @param resource $process */
	private function __construct(
		private $process,
		public readonly string $url,
	) {
	}

	public static function start(): self {
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		if ($socket === false) {
			throw new \RuntimeException('No free port for the Nominatim stub');
		}
		$name = (string)stream_socket_get_name($socket, false);
		fclose($socket);
		$port = (int)substr($name, strrpos($name, ':') + 1);

		$process = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../../fixtures/autofill/nominatim-router.php'],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
		);
		if (!is_resource($process)) {
			throw new \RuntimeException('Could not start the Nominatim stub');
		}
		$stub = new self($process, 'http://127.0.0.1:' . $port);
		$stub->waitUntilListening($port);
		return $stub;
	}

	public function stop(): void {
		proc_terminate($this->process);
		proc_close($this->process);
	}

	private function waitUntilListening(int $port): void {
		$deadline = microtime(true) + self::START_TIMEOUT_SECONDS;
		while (microtime(true) < $deadline) {
			if (!$this->isRunning()) {
				$this->stop();
				throw new \RuntimeException('The Nominatim stub exited while starting');
			}
			$probe = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.2);
			if ($probe !== false) {
				fclose($probe);
				return;
			}
			usleep(self::POLL_MICROSECONDS);
		}
		$this->stop();
		throw new \RuntimeException('The Nominatim stub did not start in time');
	}

	private function isRunning(): bool {
		return proc_get_status($this->process)['running'];
	}
}
