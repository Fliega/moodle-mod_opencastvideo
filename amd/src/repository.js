// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Requests to Moodle.
 *
 * @module     mod_opencastvideo/repository
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Pending from 'core/pending';

/** Errors after which only a new login helps. */
export const LOGGEDOUT = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/** Milliseconds until a request is given up. The server may have to ask Opencast before it answers. */
const LIMIT = 60000;

/**
 * Calls a web service without core/ajax, which leaves the page for the login when the session has ended. Whatever somebody has
 * typed, or is watching, would be gone then.
 *
 * @param {string} methodname
 * @param {object} args
 * @param {number} limit Milliseconds until the request is given up
 * @param {object} options For fetch
 * @returns {Promise}
 */
const request = async(methodname, args, limit, options = {}) => {
    const stop = new AbortController();
    const timer = window.setTimeout(() => stop.abort(), limit);
    try {
        const answer = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: stop.signal,
            ...options,
        });
        const json = await answer.json();
        // A fault of the whole request comes without a list.
        const result = Array.isArray(json) ? json[0] : json;
        if (!result || result.error) {
            const fault = result?.exception || result || {};
            throw Object.assign(new Error(fault.message || fault.error || 'failed'), {errorcode: fault.errorcode});
        }
        return result.data;
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Calls a web service of the plugin.
 *
 * @param {string} name Without the name of the plugin
 * @param {object} args
 * @returns {Promise}
 */
export const call = async(name, args) => {
    const pending = new Pending(`mod_opencastvideo/${name}`);
    try {
        return await request(`mod_opencastvideo_${name}`, args, LIMIT);
    } finally {
        pending.resolve();
    }
};

/**
 * Saves the progress. This request must never disturb the lecture: it shows no error window, and is finished by the browser even
 * when the page is closed.
 *
 * @param {object} args
 * @returns {Promise<object>}
 */
export const saveProgress = (args) => request('mod_opencastvideo_save_progress', args, 15000, {keepalive: true});

/**
 * Accepts the policy of Moodle for AI services.
 *
 * @param {number} contextid
 * @returns {Promise<object>}
 */
export const acceptPolicy = (contextid) => request('core_ai_set_policy_status', {contextid}, LIMIT);
