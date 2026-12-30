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

import Ajax from 'core/ajax';
import Config from 'core/config';

/** Errors after which only a new login helps. */
export const LOGGEDOUT = ['servicerequireslogin', 'invalidsesskey'];

/** Calls with a text that somebody has written. It has to stay in its field when saving fails. */
const WRITING = ['save_note', 'ask_question', 'reply_question'];

/**
 * Calls a web service without core/ajax, which leaves the page for the login when the session has ended.
 *
 * @param {string} name Without the name of the plugin
 * @param {object} args
 * @param {object} options For fetch
 * @returns {Promise}
 */
const request = async(name, args, options = {}) => {
    const methodname = `mod_opencastvideo_${name}`;
    const answer = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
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
};

/**
 * Calls a web service of the plugin.
 *
 * @param {string} name Without the name of the plugin
 * @param {object} args
 * @returns {Promise}
 */
export const call = (name, args) => (WRITING.includes(name) ? request(name, args)
    : Promise.resolve(Ajax.call([{methodname: `mod_opencastvideo_${name}`, args}])[0]));

/**
 * Saves the progress. This request must never disturb the lecture: it has a time limit, shows no error window, and
 * is finished by the browser even when the page is closed.
 *
 * @param {object} args
 * @returns {Promise<object>}
 */
export const saveProgress = async(args) => {
    const stop = new AbortController();
    const timer = window.setTimeout(() => stop.abort(), 15000);
    try {
        return await request('save_progress', args, {keepalive: true, signal: stop.signal});
    } finally {
        window.clearTimeout(timer);
    }
};
