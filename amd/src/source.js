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
 * Finds videos and series for the form of the activity.
 *
 * @module     mod_opencastvideo/source
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'mod_opencastvideo/repository';
import {explain} from 'mod_opencastvideo/fault';
import {make} from 'mod_opencastvideo/util';

/**
 * Asks Moodle for videos or series.
 *
 * @param {string} selector
 * @param {string} query
 * @param {Function} success
 * @param {Function} failure
 */
export const transport = async(selector, query, success, failure) => {
    const {courseid, type} = document.querySelector(selector).dataset;
    try {
        success(await call('find_sources', {courseid: Number(courseid), type, query}));
    } catch (error) {
        failure(Object.assign(error, {message: await explain(error) || error.message}));
    }
};

/**
 * Prepares the results for the list. Labels are read as HTML there, so they are built from elements.
 *
 * @param {string} selector
 * @param {Array} results
 * @returns {Array}
 */
export const processResults = (selector, results) => results.map(({value, label, note}) => ({
    value,
    label: make('span', {'class': 'ocv-source'}, [
        make('span', {text: label}),
        note ? make('small', {text: ` ${note}`}) : null,
    ]).outerHTML,
}));
