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
 * Search and podcast on the page with all videos of a course.
 *
 * @module     mod_opencastvideo/hub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {deleteCancelPromise} from 'core/notification';
import {call} from 'mod_opencastvideo/repository';
import {explain, report} from 'mod_opencastvideo/fault';
import {clock, copy, fill, highlight, icon, make, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'search_none', 'search_count', 'hit_title', 'hit_chapter', 'hit_caption', 'hit_slide', 'podcast_copy', 'podcast_copied',
    'podcast_once', 'podcast_end', 'podcast_endconfirm', 'podcast_address',
];

/**
 * One result.
 *
 * @param {object} hit
 * @param {string[]} words
 * @param {object} strings
 * @returns {HTMLElement}
 */
const buildHit = (hit, words, strings) => {
    const signs = {title: 'film', chapter: 'bookmark', caption: 'comment', slide: 'image'};
    return make('li', {}, [make('a', {href: hit.url, 'class': 'ocv-hit'}, [
        make('span', {'class': 'ocv-thumb'}, [
            hit.image ? make('img', {src: hit.image, alt: '', loading: 'lazy'}) : null,
            make('span', {'class': 'ocv-length', text: clock(hit.seconds)}),
        ]),
        make('span', {'class': 'ocv-hittext'}, [
            make('strong', {}, highlight(hit.title, words)),
            make('span', {}, highlight(hit.text, words)),
            make('small', {}, [icon(signs[hit.type]), make('span', {text: ` ${strings[`hit_${hit.type}`]} · ${hit.activity}`})]),
        ]),
    ])]);
};

/**
 * Search while somebody types.
 *
 * @param {HTMLElement} root
 * @param {object} strings
 */
const setUpSearch = (root, strings) => {
    const form = root.querySelector('[data-region="search"]');
    const field = form.querySelector('input');
    const hits = root.querySelector('[data-region="hits"]');
    const content = root.querySelector('[data-region="content"]');
    const courseid = Number(root.dataset.courseid);
    let timer = 0;
    let latest = 0;
    const run = async() => {
        const query = field.value.trim();
        const number = ++latest;
        const wanted = query.length > 1;
        content.hidden = wanted;
        hits.hidden = !wanted;
        if (!wanted) {
            hits.classList.remove('ocv-busy');
            return;
        }
        hits.classList.add('ocv-busy');
        try {
            const list = await call('search', {courseid, query});
            if (number === latest) {
                // An answer that comes late must not replace a newer one.
                const words = query.toLowerCase().split(/\s+/);
                hits.replaceChildren(
                    make(
                        'p',
                        {'class': 'ocv-info', text: list.length ? fill(strings.search_count, list.length) : strings.search_none}
                    ),
                    make('ul', {}, list.map((hit) => buildHit(hit, words, strings))),
                );
            }
        } catch (error) {
            if (number === latest) {
                // Every letter is a search, so a dialogue for each would stop the typing.
                hits.replaceChildren(make('p', {'class': 'ocv-info', role: 'alert', text: await explain(error) || error.message}));
            }
        } finally {
            if (number === latest) {
                hits.classList.remove('ocv-busy');
            }
        }
    };
    field.addEventListener('input', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(run, 300);
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(timer);
        run();
    });
};

/**
 * Own podcast address.
 *
 * @param {HTMLElement} root
 * @param {object} strings
 */
const setUpPodcast = (root, strings) => {
    const button = root.querySelector('[data-action="podcast"]');
    const courseid = Number(root.dataset.courseid);
    const place = root.querySelector('[data-region="podcastlink"]');
    const fail = (error) => report(error, (text) => {
        place.replaceChildren(make('p', {'class': 'ocv-info', role: 'alert', text}));
        place.hidden = false;
    });
    button?.addEventListener('click', async() => {
        button.disabled = true;
        try {
            const {url} = await call('create_podcast', {courseid});
            const field = make(
                'input',
                {'class': 'form-control', readonly: true, value: url, 'aria-label': strings.podcast_address}
            );
            const copyButton = make('button', {type: 'button', 'class': 'btn btn-primary', text: strings.podcast_copy});
            copyButton.addEventListener('click', async() => {
                if (await copy(url)) {
                    copyButton.textContent = strings.podcast_copied;
                } else {
                    field.select();
                }
            });
            place.replaceChildren(field, copyButton, make('small', {text: strings.podcast_once}));
            place.hidden = false;
            button.hidden = true;
        } catch (error) {
            fail(error);
        } finally {
            button.disabled = false;
        }
    });
    root.querySelector('[data-action="podcastend"]')?.addEventListener('click', async() => {
        try {
            await deleteCancelPromise(strings.podcast_end, strings.podcast_endconfirm);
        } catch (error) {
            return;
        }
        try {
            await call('delete_podcast', {courseid});
            window.location.reload();
        } catch (error) {
            fail(error);
        }
    });
};

/**
 * Starts the page.
 *
 * @param {HTMLElement} root
 */
export const init = async(root) => {
    const strings = await texts(KEYS);
    setUpSearch(root, strings);
    setUpPodcast(root, strings);
};
