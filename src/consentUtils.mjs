/*!
 * SPDX-FileCopyrightText: T-Systems International
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const ConsentState = Object.freeze({
	UNAVAILABLE: 'unavailable',
	PENDING: 'pending',
	ACCEPTED: 'accepted',
	DECLINED: 'declined',
	PARTIAL: 'partial',
})

export function classifyConsentState(state) {
	if (state === 0) {
		return ConsentState.PENDING
	}

	if (state === 1) {
		return ConsentState.ACCEPTED
	}

	if (state === -1) {
		return ConsentState.DECLINED
	}

	if (
		Array.isArray(state)
		&& state.length > 0
		&& state.every(category =>
			category !== null
			&& typeof category === 'object'
			&& typeof category.name === 'string'
			&& category.name.length > 0
			&& [0, 1, '0', '1'].includes(category.ct),
		)
	) {
		return ConsentState.PARTIAL
	}

	return ConsentState.UNAVAILABLE
}

export function hasConsentDecision(state) {
	const consent = classifyConsentState(state)

	return [
		ConsentState.ACCEPTED,
		ConsentState.DECLINED,
		ConsentState.PARTIAL,
	].includes(consent)
}

export function isDefaultLoginPage(href) {
	const url = new URL(href)

	return url.pathname.endsWith('/login')
		&& !url.searchParams.getAll('direct').includes('1')
}

export function getDelegatedLoginUrl(logins, currentUrl) {
	if (!Array.isArray(logins)) {
		return null
	}

	const login = logins.find(entry =>
		entry
		&& typeof entry.name === 'string'
		&& entry.name.toLowerCase().includes('telekom'),
	)

	if (!login || typeof login.href !== 'string' || !login.href.trim()) {
		return null
	}

	try {
		const current = new URL(currentUrl)
		const target = new URL(login.href, current)

		if (
			!['http:', 'https:'].includes(target.protocol)
			|| target.origin !== current.origin
			|| target.username
			|| target.password
			|| target.href === current.href
		) {
			return null
		}

		return target.href
	} catch {
		return null
	}
}
