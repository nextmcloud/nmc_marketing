<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: T-Systems International
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NmcMarketing\Tests;

use OCA\NmcMarketing\Listener\CSPListener;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class CSPListenerTest extends TestCase {

	private function createListener(
		array $configuration,
		string $path = '/login',
		string $scriptName = '/index.php',
	): CSPListener {
		$request = $this->createStub(IRequest::class);

		$request->method('getScriptName')
			->willReturn($scriptName);

		$request->method('getPathInfo')
			->willReturn($path);

		$config = $this->createStub(IConfig::class);

		$config->method('getSystemValue')
			->willReturnCallback(
				static function ($key, $default = '') use ($configuration) {
					return $key === 'nmc_marketing'
						? $configuration
						: $default;
				},
			);

		return new CSPListener(
			$request,
			$config,
			new NullLogger(),
		);
	}

	private function getPolicy(
		CSPListener $listener,
		bool $withNonce = false,
	): string {
		$policy = null;

		$event = $this->createMock(
			AddContentSecurityPolicyEvent::class,
		);

		$event->expects(self::once())
			->method('addPolicy')
			->willReturnCallback(
				static function (
					EmptyContentSecurityPolicy $csp,
				) use (&$policy): void {
					$policy = $csp;
				},
			);

		$listener->handle($event);

		self::assertInstanceOf(
			EmptyContentSecurityPolicy::class,
			$policy,
		);

		if ($withNonce) {
			$policy->useJsNonce('test-nonce');
		}

		return $policy->buildPolicy();
	}

	public function testTrustedDomains(): void {
		$listener = $this->createListener([
			'trusted_script_urls' => [
				'https://tags.example.com/utag.js',
			],
			'trusted_font_urls' => [
				'https://fonts.example.com/fonts/',
			],
			'trusted_image_urls' => [
				'https://images.example.com/tracking/pixel',
			],
		]);

		$policy = $this->getPolicy($listener, true);

		self::assertStringContainsString(
			'https://tags.example.com',
			$policy,
		);

		self::assertStringContainsString(
			'https://fonts.example.com',
			$policy,
		);

		self::assertStringContainsString(
			'https://images.example.com',
			$policy,
		);

		self::assertStringContainsString(
			"'strict-dynamic'",
			$policy,
		);

		self::assertStringNotContainsString(
			'/utag.js',
			$policy,
		);
	}

	public function testInvalidDomainsAreIgnored(): void {
		$listener = $this->createListener([
			'trusted_script_urls' => [
				'https://tags.example.com/utag.js',
				'javascript:alert(1)',
				'*',
				'https://user:password@example.com',
			],
		]);

		$policy = $this->getPolicy($listener);

		self::assertStringContainsString(
			'https://tags.example.com',
			$policy,
		);

		self::assertStringNotContainsString(
			'javascript:',
			$policy,
		);

		self::assertStringNotContainsString(
			'user:password',
			$policy,
		);

		self::assertStringNotContainsString('*', $policy);
	}

	public function testLegacyInlineScriptsCanBeDisabled(): void {
		$listener = $this->createListener([
			'trusted_script_urls' => [
				'https://tags.example.com',
			],
			'allow_legacy_inline_scripts' => false,
		]);

		$policy = $this->getPolicy($listener);

		self::assertStringNotContainsString(
			"'unsafe-inline'",
			$policy,
		);
	}

	public function testLegacyInlineScriptsOnLogin(): void {
		$listener = $this->createListener([
			'allow_legacy_inline_scripts' => true,
		]);

		$policy = $this->getPolicy($listener);

		self::assertStringContainsString(
			"'unsafe-inline'",
			$policy,
		);
	}

	public function testLegacyInlineScriptsNotAllowedOnFilesPage(): void {
		$listener = $this->createListener([
			'allow_legacy_inline_scripts' => true,
		], '/apps/files');

		$policy = $this->getPolicy($listener);

		self::assertStringNotContainsString(
			"'unsafe-inline'",
			$policy,
		);
	}

	public function testMissingConfiguration(): void {
		$listener = $this->createListener([]);

		$event = $this->createMock(
			AddContentSecurityPolicyEvent::class,
		);

		$event->expects(self::never())
			->method('addPolicy');

		$listener->handle($event);
	}

	public function testNonPageRequest(): void {
		$listener = $this->createListener(
			[
				'trusted_script_urls' => [
					'https://tags.example.com',
				],
			],
			'/dav',
			'/remote.php',
		);

		$event = $this->createMock(
			AddContentSecurityPolicyEvent::class,
		);

		$event->expects(self::never())
			->method('addPolicy');

		$listener->handle($event);
	}

	public function testUnrelatedEvent(): void {
		$listener = $this->createListener([]);

		$listener->handle(new Event());

		$this->addToAssertionCount(1);
	}
}
