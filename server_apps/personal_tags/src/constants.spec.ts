/*!
 * SPDX-FileCopyrightText: 2026 Personal tags contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { DAV_NAMESPACE, DAV_PROPERTY } from './constants.ts'

describe('WebDAV property', () => {
	// The server serves the property under this name (PersonalTagsPlugin::TAGS_PROPERTY); both have to change together.
	it('is in the project namespace', () => {
		expect(DAV_NAMESPACE).toBe('https://github.com/michael-markl/advanced-tags-for-nextcloud/ns/personal-tags')
		expect(DAV_PROPERTY).toBe('pt:personal-tags')
	})
})
