<?php

declare(strict_types=1);

/**
 * @copyright Copyright (c) 2023 T-Systems International
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NmcMarketing\Listener;

use OCA\NmcMarketing\AppInfo\Application;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use Psr\Log\LoggerInterface;

/**
 * @implements IEventListener<AddContentSecurityPolicyEvent>
 */
class CSPListener implements IEventListener {
	private const LOGIN_PATHS = [
		'/',
		'/login',
		'/login/flow/grant',
	];

	public function __construct(
		private readonly IRequest $request,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof AddContentSecurityPolicyEvent) {
			return;
		}

		if (!$this->isPageLoad()) {
			return;
		}

		$marketingConfig = $this->config->getSystemValue(
			Application::APP_ID,
			[]
		);

		if (!is_array($marketingConfig) || $marketingConfig === []) {
			return;
		}

		$policy = new EmptyContentSecurityPolicy();

		$policy->useStrictDynamic(true);

		foreach (
			$this->getTrustedOrigins(
				$marketingConfig,
				'trusted_script_urls'
			) as $origin
		) {
			$policy->addAllowedScriptDomain($origin);
		}

		foreach (
			$this->getTrustedOrigins(
				$marketingConfig,
				'trusted_font_urls'
			) as $origin
		) {
			$policy->addAllowedFontDomain($origin);
		}

		foreach (
			$this->getTrustedOrigins(
				$marketingConfig,
				'trusted_image_urls'
			) as $origin
		) {
			$policy->addAllowedImageDomain($origin);
		}

		// Preserve the existing legacy exception for the login
		// pages until the Telekom marketing integration has
		// been verified without unsafe-inline.
		$allowLegacyInlineScripts
			= $marketingConfig['allow_legacy_inline_scripts'] ?? true;

		if (
			$allowLegacyInlineScripts === true
			&& in_array(
				$this->request->getPathInfo(),
				self::LOGIN_PATHS,
				true
			)
		) {
			$policy->addAllowedScriptDomain("'unsafe-inline'");
		}

		$event->addPolicy($policy);
	}

	private function isPageLoad(): bool {
		return basename($this->request->getScriptName()) === 'index.php';
	}

	/**
	 * Normalize configured URLs into unique CSP origins.
	 *
	 * @return string[]
	 */
	private function getTrustedOrigins(
		array $config,
		string $key,
	): array {
		$urls = $config[$key] ?? [];

		if (!is_array($urls)) {
			$this->logger->warning(
				'Invalid CSP allowlist configuration: {key}',
				[
					'app' => Application::APP_ID,
					'key' => $key,
				]
			);

			return [];
		}

		$origins = [];

		foreach ($urls as $url) {
			$origin = is_string($url)
				? $this->normalizeOrigin($url)
				: null;

			if ($origin === null) {
				$this->logger->warning(
					'Ignoring invalid CSP source in {key}',
					[
						'app' => Application::APP_ID,
						'key' => $key,
					]
				);

				continue;
			}

			$origins[] = $origin;
		}

		return array_values(array_unique($origins));
	}

	/**
	 * Strip paths, query parameters and fragments from URLs.
	 */
	private function normalizeOrigin(string $url): ?string {
		$url = trim($url);

		if (
			$url === ''
			|| preg_match('/[\x00-\x20\x7f]/', $url) === 1
		) {
			return null;
		}

		if (str_starts_with($url, '//')) {
			$url = 'https:' . $url;
		} elseif (!str_contains($url, '://')) {
			$url = 'https://' . $url;
		}

		$parts = parse_url($url);

		if (
			!is_array($parts)
			|| empty($parts['host'])
			|| isset($parts['user'])
			|| isset($parts['pass'])
		) {
			return null;
		}

		$scheme = strtolower($parts['scheme'] ?? '');

		if (!in_array($scheme, ['http', 'https'], true)) {
			return null;
		}

		$host = strtolower($parts['host']);

		// Allow explicitly configured wildcard subdomains,
		// but never an unrestricted wildcard source.
		$validationHost = str_starts_with($host, '*.')
			? substr($host, 2)
			: $host;

		if (!str_contains($validationHost, '.')
			&& filter_var(
				trim($validationHost, '[]'),
				FILTER_VALIDATE_IP
			) === false
		) {
			return null;
		}

		$isValidDomain = filter_var(
			$validationHost,
			FILTER_VALIDATE_DOMAIN,
			FILTER_FLAG_HOSTNAME
		) !== false;

		$isValidIp = filter_var(
			trim($validationHost, '[]'),
			FILTER_VALIDATE_IP
		) !== false;

		if (!$isValidDomain && !$isValidIp) {
			return null;
		}

		$port = isset($parts['port'])
			? ':' . $parts['port']
			: '';

		return $scheme . '://' . $host . $port;
	}
}
