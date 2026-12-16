<?php

declare(strict_types=1);

/**
 * @copyright Copyright (c) 2023 T-Systems International
 *
 * @author B. Rederlechner <bernd.rederlechner@t-systems.com>
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NmcMarketing\Listener;

use OC\Security\CSP\ContentSecurityPolicyNonceManager;
use OCA\NmcMarketing\AppInfo\Application;
use OCP\AppFramework\Http\Events\BeforeLoginTemplateRenderedEvent;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * @implements IEventListener<BeforeTemplateRenderedEvent|BeforeLoginTemplateRenderedEvent>
 */
class BeforeTemplateRenderedListener implements IEventListener {
	private const DEFAULT_MOBILE_USER_AGENTS = [
		'Nextcloud-android',
		'MagentaCLOUD-android',
		'Magenta-android',
		'Nextcloud-iOS',
		'MagentaCLOUD-iOS',
		'Nextcloud iOS',
		'MagentaCLOUD iOS',
		'Magenta-iOS',
		'(Android)',
		'(iOS)',
	];

	private bool $assetsLoaded = false;

	public function __construct(
		private readonly IConfig $config,
		private readonly IAppConfig $appConfig,
		private readonly IRequest $request,
		private readonly ContentSecurityPolicyNonceManager $nonceManager,
		private readonly LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (
			!$event instanceof BeforeTemplateRenderedEvent
			&& !$event instanceof BeforeLoginTemplateRenderedEvent
		) {
			return;
		}

		if ($this->assetsLoaded) {
			return;
		}

		$userAgent = (string)$this->request->getHeader('USER_AGENT');

		// Do not inject browser marketing assets into mobile clients.
		if ($this->isMobileUserAgent($userAgent)) {
			return;
		}

		$this->assetsLoaded = true;

		// Load the local consent integration even if the external
		// marketing configuration is unavailable.
		Util::addScript(Application::APP_ID, 'consent');

		$marketingConfig = $this->config->getSystemValue(
			Application::APP_ID,
			[]
		);

		if (!is_array($marketingConfig)) {
			$this->logger->warning(
				'Invalid NMC marketing configuration',
				['app' => Application::APP_ID]
			);

			return;
		}

		$utagUrl = $marketingConfig['url'] ?? null;

		if (!$this->isValidScriptUrl($utagUrl)) {
			$this->logger->warning(
				'Missing or invalid NMC marketing script URL',
				['app' => Application::APP_ID]
			);

			return;
		}

		$nonce = $this->nonceManager->getNonce();
		$cacheBuster = $this->getCacheBuster();

		$separator = str_contains($utagUrl, '?') ? '&' : '?';

		$scriptUrl = $utagUrl
			. $separator
			. 'nmcv='
			. rawurlencode($cacheBuster);

		Util::addHeader(
			'script',
			[
				'nonce' => $nonce,
				'src' => $scriptUrl,
			],
			''
		);
	}

	private function getCacheBuster(): string {
		try {
			return (string)$this->appConfig->getValueInt(
				'theming',
				'cachebuster',
				0
			);
		} catch (AppConfigTypeConflictException) {
			// Support instances where the cachebuster is still
			// stored as a legacy string configuration value.
			try {
				return $this->appConfig->getValueString(
					'theming',
					'cachebuster',
					'0'
				);
			} catch (AppConfigTypeConflictException) {
				$this->logger->warning(
					'Invalid theming cachebuster configuration',
					['app' => Application::APP_ID]
				);

				return '0';
			}
		}
	}

	private function isValidScriptUrl(mixed $url): bool {
		if (
			!is_string($url)
			|| filter_var($url, FILTER_VALIDATE_URL) === false
		) {
			return false;
		}

		$parts = parse_url($url);

		if (!is_array($parts)) {
			return false;
		}

		return strtolower($parts['scheme'] ?? '') === 'https'
			&& !empty($parts['host'])
			&& !isset($parts['user'])
			&& !isset($parts['pass'])
			&& !isset($parts['fragment']);
	}

	private function isMobileUserAgent(string $userAgent): bool {
		$mobileUserAgents = $this->config->getSystemValue(
			'nmc_marketing.mobile_user_agents',
			self::DEFAULT_MOBILE_USER_AGENTS
		);

		if (!is_array($mobileUserAgents)) {
			$mobileUserAgents = self::DEFAULT_MOBILE_USER_AGENTS;
		}

		foreach ($mobileUserAgents as $mobileUserAgent) {
			if (
				is_string($mobileUserAgent)
				&& $mobileUserAgent !== ''
				&& str_contains($userAgent, $mobileUserAgent)
			) {
				return true;
			}
		}

		return false;
	}
}
