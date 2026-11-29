<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Listener;

use OCA\Tripbook\Listener\RenderReferenceListener;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\Event;
use OCP\Server;
use OCP\Util;
use PHPUnit\Framework\TestCase;

final class RenderReferenceListenerTest extends TestCase {
	private const string SCRIPT = 'tripbook/js/tripbook-reference';

	public function testLoadsTheWidgetWhenLinksAreRendered(): void {
		Server::get(RenderReferenceListener::class)->handle(new RenderReferenceEvent());

		$this->assertContains(self::SCRIPT, Util::getScripts());
	}

	public function testIgnoresOtherEvents(): void {
		$before = Util::getScripts();

		Server::get(RenderReferenceListener::class)->handle(new Event());

		$this->assertSame($before, Util::getScripts());
	}
}
