/*!
 * SPDX-FileCopyrightText: 2023 T-Systems International
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state'
import { translate as t } from '@nextcloud/l10n'

import {
	classifyConsentState,
	ConsentState,
	getDelegatedLoginUrl,
	hasConsentDecision,
	isDefaultLoginPage,
} from './consentUtils.mjs'

const APP_ID = 'nmc_marketing'
const LOG_PREFIX = `[${APP_ID}]`

const CONSENT_CHECK_INTERVAL = 250
const CONSENT_CHECK_TIMEOUT = 15000

const CONSENT_EVENTS = [
	'consentChanged',
	'consent_loaded',
	'consent_updated',
]

/**
 * Find the Telekom OIDC login provider.
 *
 * The original provider URL, including its query parameters,
 * must be preserved.
 */
function getDelegatedLogin() {
	try {
		const logins = loadState('core', 'alternativeLogins', [])

		return getDelegatedLoginUrl(logins, window.location.href)
	} catch (error) {
		console.warn(
			LOG_PREFIX,
			'Failed to load alternative login providers',
			error,
		)

		return null
	}
}

/**
 * Hide the regular login form while the consent layer is active.
 *
 * Do not hide the complete wrapper because the marketing
 * integration may add additional elements dynamically.
 */
function hideLogins() {
	const wrapper = document.querySelector('.wrapper')

	if (!wrapper) {
		console.warn(LOG_PREFIX, 'Login wrapper not found')
		return null
	}

	Array.from(wrapper.children).forEach((child) => {
		child.style.visibility = 'hidden'
	})

	return wrapper
}

/**
 * Read the current Tealium GDPR consent state.
 *
 * Consent state classification is handled by consentUtils.mjs.
 *
 * Return undefined if the consent manager is unavailable
 * or has not yet finished initializing.
 */
function getConsentState() {
	try {
		const gdpr = window.utag?.gdpr

		if (typeof gdpr?.getConsentState !== 'function') {
			return undefined
		}

		return gdpr.getConsentState()
	} catch {
		// Tealium may still be initializing.
		return undefined
	}
}

/**
 * Initialize the automatic Telekom browser login.
 */
function initializeConsentLogin() {
	// Exclude direct administrator login, client login flows
	// and other Nextcloud pages.
	if (!isDefaultLoginPage(window.location.href)) {
		return
	}

	const delegatedLoginUrl = getDelegatedLogin()

	if (!delegatedLoginUrl) {
		return
	}

	const wrapper = hideLogins()

	let redirected = false
	let checkTimer = null
	let checkDeadline = 0
	let errorNotice = null

	/**
	 * Cancel any scheduled consent check.
	 */
	function clearCheckTimer() {
		if (checkTimer !== null) {
			window.clearTimeout(checkTimer)
			checkTimer = null
		}
	}

	/**
	 * Remove the consent service error notification.
	 */
	function clearErrorNotice() {
		errorNotice?.remove()
		errorNotice = null
	}

	/**
	 * Inform the user if the consent service is unavailable.
	 */
	function showErrorNotice() {
		if (errorNotice) {
			return
		}

		console.warn(LOG_PREFIX, 'Consent service is unavailable')

		errorNotice = document.createElement('p')
		errorNotice.setAttribute('role', 'alert')
		errorNotice.textContent = t(
			APP_ID,
			'The cookie settings could not be loaded. Please reload the page.',
		)

		const container = wrapper ?? document.body
		container.appendChild(errorNotice)
	}

	/**
	 * Remove event listeners and scheduled checks.
	 */
	function cleanup() {
		clearCheckTimer()

		CONSENT_EVENTS.forEach((event) => {
			window.removeEventListener(event, startConsentCheck)
		})

		window.removeEventListener('load', startConsentCheck)
		window.removeEventListener('pageshow', startConsentCheck)
	}

	/**
	 * Redirect to the Telekom OIDC login provider.
	 */
	function redirectToTelekom() {
		if (redirected) {
			return
		}

		redirected = true

		cleanup()
		clearErrorNotice()

		// Prevent the intermediate Nextcloud login page from
		// creating a redirect loop in the browser history.
		window.location.replace(delegatedLoginUrl)
	}

	/**
	 * Check whether the user has made a consent decision.
	 *
	 * Accepted, declined and partial consent decisions permit
	 * the login redirect. Missing or invalid decisions do not.
	 */
	function checkConsent() {
		clearCheckTimer()

		if (redirected) {
			return
		}

		const rawState = getConsentState()

		if (hasConsentDecision(rawState)) {
			redirectToTelekom()
			return
		}

		const state = classifyConsentState(rawState)

		if (state === ConsentState.PENDING) {
			clearErrorNotice()
		}

		if (Date.now() < checkDeadline) {
			checkTimer = window.setTimeout(
				checkConsent,
				CONSENT_CHECK_INTERVAL,
			)

			return
		}

		if (state === ConsentState.UNAVAILABLE) {
			showErrorNotice()
		}
	}

	/**
	 * Start or restart the bounded consent polling process.
	 */
	function startConsentCheck() {
		if (redirected) {
			return
		}

		clearCheckTimer()

		checkDeadline = Date.now() + CONSENT_CHECK_TIMEOUT

		checkConsent()
	}

	// Preserve the existing MagentaCLOUD consent event and
	// support additional Tealium consent notifications.
	CONSENT_EVENTS.forEach((event) => {
		window.addEventListener(event, startConsentCheck)
	})

	// Handle delayed initialization and restored browser pages.
	window.addEventListener('load', startConsentCheck, { once: true })
	window.addEventListener('pageshow', startConsentCheck)

	// Handle previously stored consent and delayed initialization.
	startConsentCheck()
}

if (document.readyState === 'loading') {
	document.addEventListener(
		'DOMContentLoaded',
		initializeConsentLogin,
		{ once: true },
	)
} else {
	initializeConsentLogin()
}
