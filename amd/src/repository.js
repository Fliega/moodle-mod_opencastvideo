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

/**
 * Calls a web service of the plugin.
 *
 * @param {string} name Without the name of the plugin
 * @param {object} args
 * @returns {Promise}
 */
export const call = (name, args) => Promise.resolve(Ajax.call([{methodname: `mod_opencastvideo_${name}`, args}])[0]);

/**
 * Saves the progress. This request must never disturb the lecture: it has a time limit, shows no error window, and
 * is finished by the browser even when the page is closed.
 *
 * @param {object} args
 * @returns {Promise<object>}
 */
export const saveProgress = async(args) => {
    const name = 'mod_opencastvideo_save_progress';
    const stop = new AbortController();
    const timer = window.setTimeout(() => stop.abort(), 15000);
    try {
        const answer = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${name}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname: name, args}]),
            keepalive: true,
            signal: stop.signal,
        });
        const [result] = await answer.json();
        if (!result || result.error) {
            throw new Error(result?.exception?.errorcode || 'failed');
        }
        return result.data;
    } finally {
        window.clearTimeout(timer);
    }
};
