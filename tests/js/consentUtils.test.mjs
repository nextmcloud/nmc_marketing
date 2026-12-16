/*!
 * SPDX-FileCopyrightText: T-Systems International
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import assert from 'node:assert/strict'
import { describe, test } from 'node:test'

import {
	ConsentState,
	classifyConsentState,
	getDelegatedLoginUrl,
	hasConsentDecision,
	isDefaultLoginPage,
} from '../../src/consentUtils.mjs'

const BASE_URL = 'https://cloud.example.com'
const LOGIN_URL = `${BASE_URL}/login`
const OIDC_URL = `${BASE_URL}/apps/user_oidc/login/1`

describe('Consent state', () => {
	test('No consent decision is pending', () => {
		assert.equal(
			classifyConsentState(0),
			ConsentState.PENDING,
		)

		assert.equal(hasConsentDecision(0), false)
	})

	test('Full consent permits login redirect', () => {
		assert.equal(
			classifyConsentState(1),
			ConsentState.ACCEPTED,
		)

		assert.equal(hasConsentDecision(1), true)
	})

	test('Declined consent permits login redirect', () => {
		assert.equal(
			classifyConsentState(-1),
			ConsentState.DECLINED,
		)

		assert.equal(hasConsentDecision(-1), true)
	})

	test('Partial consent permits login redirect', () => {
		const categories = [
			{ name: 'analytics', ct: '1' },
			{ name: 'personalization', ct: '0' },
		]

		assert.equal(
			classifyConsentState(categories),
			ConsentState.PARTIAL,
		)

		assert.equal(hasConsentDecision(categories), true)
	})

	test('Unavailable consent manager must not redirect', () => {
		for (const state of [
			undefined,
			null,
			false,
			true,
			'',
			'1',
			2,
			{},
			[],
			[{}],
			[{ name: 'analytics', ct: 'invalid' }],
		]) {
			assert.equal(
				classifyConsentState(state),
				ConsentState.UNAVAILABLE,
			)

			assert.equal(hasConsentDecision(state), false)
		}
	})
})

describe('Login routing', () => {
	test('Default browser login', () => {
		assert.equal(
			isDefaultLoginPage(LOGIN_URL),
			true,
		)
	})

	test('Login after logout', () => {
		assert.equal(
			isDefaultLoginPage(`${LOGIN_URL}?clear=1`),
			true,
		)
	})

	test('Direct login is excluded', () => {
		assert.equal(
			isDefaultLoginPage(`${LOGIN_URL}?direct=1`),
			false,
		)
	})

	test('Desktop client login flow is excluded', () => {
		assert.equal(
			isDefaultLoginPage(`${BASE_URL}/login/flow`),
			false,
		)
	})

	test('Client login grant is excluded', () => {
		assert.equal(
			isDefaultLoginPage(`${BASE_URL}/login/flow/grant`),
			false,
		)
	})

	test('Two-factor authentication is excluded', () => {
		assert.equal(
			isDefaultLoginPage(`${BASE_URL}/login/challenge/totp`),
			false,
		)
	})

	test('Nextcloud subdirectory installations are supported', () => {
		assert.equal(
			isDefaultLoginPage(`${BASE_URL}/nextcloud/index.php/login`),
			true,
		)
	})
})

describe('OIDC provider selection', () => {
	test('Select Telekom provider', () => {
		const logins = [
			{
				name: 'Other provider',
				href: '/apps/user_oidc/login/2',
			},
			{
				name: 'Anmelden mit Telekom',
				href: '/apps/user_oidc/login/1',
			},
		]

		assert.equal(
			getDelegatedLoginUrl(logins, LOGIN_URL),
			OIDC_URL,
		)
	})

	test('No Telekom provider configured', () => {
		assert.equal(
			getDelegatedLoginUrl([], LOGIN_URL),
			null,
		)
	})

	test('Missing initial state', () => {
		assert.equal(
			getDelegatedLoginUrl(undefined, LOGIN_URL),
			null,
		)
	})

	test('Reject unsafe redirect URLs', () => {
		for (const href of [
			'https://external.example.com/login',
			'//external.example.com/login',
			'javascript:alert(1)',
			'data:text/html,test',
			'',
			LOGIN_URL,
		]) {
			assert.equal(
				getDelegatedLoginUrl(
					[{ name: 'Telekom', href }],
					LOGIN_URL,
				),
				null,
			)
		}
	})
})
