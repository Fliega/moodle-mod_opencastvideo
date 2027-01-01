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
 * Says what went wrong with a request.
 *
 * @module     mod_opencastvideo/fault
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {exception as showException} from 'core/notification';
import {LOGGEDOUT} from 'mod_opencastvideo/repository';
import {texts} from 'mod_opencastvideo/util';

// Asked for when the page opens, because without a connection or a login it is too late.
const loading = texts(['nologin', 'noanswer', 'textloggedout', 'textnotsaved']).catch(() => ({}));

/**
 * Whether only a new login helps.
 *
 * @param {Error} error
 * @returns {boolean}
 */
export const isLoggedOut = (error) => LOGGEDOUT.includes(error.errorcode);

/**
 * Sentence for a request without a usable answer.
 *
 * @param {Error} error
 * @param {boolean} written Whether somebody has typed what was sent
 * @returns {Promise<string>} Empty if Moodle has answered with a reason of its own
 */
export const explain = async(error, written = false) => {
    if (error.errorcode && !isLoggedOut(error)) {
        return '';
    }
    const strings = await loading;
    if (isLoggedOut(error)) {
        return (written ? strings.textloggedout : strings.nologin) || error.message;
    }
    return (written ? strings.textnotsaved : strings.noanswer) || error.message;
};

/**
 * Shows the reason of Moodle in a dialogue, and everything else as a short message. A dialogue needs files that may not load now.
 *
 * @param {Error} error
 * @param {Function} toast Shows a short message
 * @param {boolean} written Whether somebody has typed what was sent
 */
export const report = async(error, toast, written = false) => {
    const text = await explain(error, written);
    if (text) {
        toast(text);
    } else {
        showException(error);
    }
};
