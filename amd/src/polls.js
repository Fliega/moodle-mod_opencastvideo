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
 * Short polls that stop the video for a moment.
 *
 * @module     mod_opencastvideo/polls
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {exception as showException} from 'core/notification';
import {fill, make, texts} from 'mod_opencastvideo/util';

const KEYS = ['poll_continue', 'poll_skip', 'poll_votes', 'poll_anonymous', 'poll_title'];

/**
 * Shows how the class has answered.
 *
 * @param {object} poll
 * @param {object} strings
 * @returns {HTMLElement}
 */
const buildResult = (poll, strings) => {
    const all = poll.counts.reduce((sum, count) => sum + count, 0);
    return make('div', {'class': 'ocv-result', role: 'status'}, [
        ...poll.options.map((option, i) => {
            const percent = all ? Math.round(100 * poll.counts[i] / all) : 0;
            const bar = make('span');
            bar.style.width = `${percent}%`;
            return make('div', {'class': `ocv-resultrow${poll.choice === i ? ' ocv-own' : ''}`}, [
                make('span', {text: option}),
                make('span', {text: `${percent}%`}),
                make('span', {'class': 'ocv-bar'}, [bar]),
            ]);
        }),
        make('small', {text: fill(strings.poll_votes, all)}),
    ]);
};

/**
 * Starts the polls.
 *
 * @param {object} page
 */
export const init = async(page) => {
    const strings = await texts(KEYS);
    const skipped = new Set();

    const open = async(poll) => {
        await page.player.pause();
        const go = make('button', {type: 'button', 'class': 'btn btn-light', text: strings.poll_skip});
        const place = make('div', {'class': 'ocv-choices', role: 'group'});
        const card = make('div', {'class': 'ocv-card ocv-poll', role: 'dialog', 'aria-label': strings.poll_title, tabindex: -1}, [
            make('strong', {text: poll.text}),
            place,
            make('div', {'class': 'ocv-cardactions'}, [make('small', {text: strings.poll_anonymous}), go]),
        ]);
        go.addEventListener('click', () => {
            skipped.add(poll.id);
            page.play();
        });
        place.append(...poll.options.map((option, i) => {
            const button = make('button', {type: 'button', 'class': 'ocv-choice', text: option});
            button.addEventListener('click', async() => {
                place.querySelectorAll('button').forEach((one) => {
                    one.disabled = true;
                });
                try {
                    const {counts} = await page.call('answer_poll', {id: poll.id, choice: i});
                    Object.assign(poll, {counts, choice: i});
                    place.replaceChildren(buildResult(poll, strings));
                    go.textContent = strings.poll_continue;
                    go.focus();
                } catch (error) {
                    place.querySelectorAll('button').forEach((one) => {
                        one.disabled = false;
                    });
                    showException(error);
                }
            });
            return button;
        }));
        if (document.fullscreenElement && !document.fullscreenElement.contains(page.region('overlay'))) {
            await document.exitFullscreen();
        }
        page.overlay(card);
        card.focus();
    };

    page.player.on('time', ({time, before}) => {
        if (!page.player.playing || time <= before || time - before > 3) {
            return;
        }
        const poll = page.data.polls.find((one) => (
            one.choice === null && !skipped.has(one.id) && before <= one.seconds && time >= one.seconds
        ));
        if (poll) {
            open(poll);
        }
    });
};
