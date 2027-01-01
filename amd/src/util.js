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
 * Small helpers for the pages of the activity.
 *
 * @module     mod_opencastvideo/util
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

/**
 * Seconds as "4:05" or "1:04:05".
 *
 * @param {number} value
 * @returns {string}
 */
export const clock = (value) => {
    const seconds = Math.max(0, Math.floor(value));
    const pad = (number) => String(number).padStart(2, '0');
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    return hours ? `${hours}:${pad(minutes)}:${pad(seconds % 60)}` : `${minutes}:${pad(seconds % 60)}`;
};

/**
 * Text such as "4:05" as seconds.
 *
 * @param {string} text
 * @returns {number|null} Null if this is not a time
 */
export const seconds = (text) => {
    const value = text.trim();
    if (!/^\d+(:\d{1,2}){0,2}$/.test(value)) {
        return null;
    }
    return value.split(':').reduce((sum, part) => sum * 60 + Number(part), 0);
};

/**
 * Creates an element. Texts are never read as HTML.
 *
 * @param {string} tag
 * @param {object} attributes A text goes into "text", a list of classes into "class"
 * @param {Array} children Elements
 * @returns {HTMLElement}
 */
export const make = (tag, attributes = {}, children = []) => {
    const element = document.createElement(tag);
    Object.entries(attributes).forEach(([name, value]) => {
        if (name === 'text') {
            element.textContent = value;
        } else if (value === true) {
            element.setAttribute(name, '');
        } else if (value !== false && value !== null && value !== undefined) {
            element.setAttribute(name, value);
        }
    });
    element.append(...children.filter(Boolean));
    return element;
};

/**
 * Icon that is only decoration.
 *
 * @param {string} name
 * @returns {HTMLElement}
 */
export const icon = (name) => make('i', {'class': `fa fa-${name}`, 'aria-hidden': 'true'});

/**
 * Loads texts of the plugin.
 *
 * @param {string[]} keys
 * @returns {Promise<object>} Texts by key
 */
export const texts = async(keys) => {
    const values = await getStrings(keys.map((key) => ({key, component: 'mod_opencastvideo'})));
    return Object.fromEntries(keys.map((key, i) => [key, values[i]]));
};

/**
 * Puts a value into a text.
 *
 * @param {string} text
 * @param {string|number|object} value
 * @returns {string}
 */
export const fill = (text, value) => {
    if (typeof value === 'object') {
        return text.replace(/\{\$a->(\w+)\}/g, (whole, name) => value[name] ?? whole);
    }
    return text.replace('{$a}', () => value);
};

/**
 * Text with the searched words marked.
 *
 * @param {string} text
 * @param {string[]} words In small letters
 * @returns {Node[]}
 */
export const highlight = (text, words) => {
    const wanted = words.filter((word) => word.length > 1).map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!wanted.length) {
        return [document.createTextNode(text)];
    }
    return text.split(new RegExp(`(${wanted.join('|')})`, 'gi')).map((part, i) => (
        i % 2 ? make('mark', {text: part}) : document.createTextNode(part)
    ));
};

/**
 * Milliseconds in which a short message can be read.
 *
 * @param {string} text
 * @returns {number}
 */
export const readingTime = (text) => Math.max(3500, 80 * text.length);

/**
 * Setting of this browser. Private windows can refuse the storage.
 *
 * @param {string} name
 * @param {string|null} value Undefined to read
 * @returns {string|null}
 */
export const remember = (name, value) => {
    try {
        if (value === undefined) {
            return window.localStorage.getItem(`mod_opencastvideo_${name}`);
        }
        window.localStorage.setItem(`mod_opencastvideo_${name}`, value);
    } catch (error) {
        return null;
    }
    return value;
};

/**
 * Copies a text.
 *
 * @param {string} text
 * @returns {Promise<boolean>} False if the browser refuses
 */
export const copy = async(text) => {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch (error) {
        const field = make('textarea', {'class': 'ocv-copyfield'});
        field.value = text;
        document.body.append(field);
        field.select();
        const done = document.execCommand('copy');
        field.remove();
        return done;
    }
};
