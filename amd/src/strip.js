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
 * Time line under the player.
 *
 * @module     mod_opencastvideo/strip
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {clock, make, texts} from 'mod_opencastvideo/util';

const LENGTH = 10;
const SVG = 'http://www.w3.org/2000/svg';

export default class Strip {
    /**
     * @param {object} page
     */
    constructor(page) {
        this.page = page;
        this.duration = Math.max(1, page.data.duration);
        this.counts = [...page.data.watched].map((sign) => parseInt(sign, 36) || 0);
        page.region('total').textContent = clock(this.duration);
        this.segments();
        this.chips();
        this.curve();
        this.marks();
        this.paint();
        page.player.on('time', ({time}) => this.move(time));
        page.root.addEventListener('ocv-marks', () => this.marks());
        const track = page.region('strip');
        track.addEventListener('click', (event) => page.play(this.at(event)));
        track.addEventListener('pointermove', (event) => {
            page.region('hover').textContent = this.label(this.at(event));
        });
        track.addEventListener('pointerleave', () => {
            page.region('hover').textContent = '';
        });
    }

    /**
     * Position of the pointer in the video.
     *
     * @param {PointerEvent} event
     * @returns {number} Seconds
     */
    at(event) {
        const box = this.page.region('track').getBoundingClientRect();
        const part = Math.min(1, Math.max(0, (event.clientX - box.left) / box.width));
        return Math.floor((this.page.root.dir === 'rtl' ? 1 - part : part) * (this.duration - 1));
    }

    /**
     * Time with the chapter it belongs to.
     *
     * @param {number} time
     * @returns {string}
     */
    label(time) {
        const chapter = this.page.data.chapters.filter((one) => one.seconds <= time).pop();
        return clock(time) + (chapter ? ` · ${chapter.title}` : '');
    }

    /**
     * Draws one part for each chapter.
     */
    segments() {
        const chapters = this.page.data.chapters.length ? this.page.data.chapters : [{seconds: 0}];
        this.parts = chapters.map((chapter, i) => {
            const start = i ? chapter.seconds : 0;
            const end = chapters[i + 1]?.seconds ?? this.duration;
            const fill = make('span');
            const element = make('span', {'class': 'ocv-segment'}, [fill]);
            element.style.flexGrow = Math.max(0.001, end - start);
            return {start, end, fill, element};
        });
        this.page.region('segments').replaceChildren(...this.parts.map((part) => part.element));
    }

    /**
     * Shows the chapters as buttons.
     */
    chips() {
        const box = this.page.region('chapters');
        if (!box) {
            return;
        }
        this.buttons = this.page.data.chapters.map((chapter) => {
            const button = make('button', {type: 'button', 'class': 'ocv-chapter', title: chapter.title}, [
                make('span', {'class': 'ocv-time', text: clock(chapter.seconds)}),
                make('span', {text: chapter.title}),
            ]);
            button.addEventListener('click', () => this.page.play(chapter.seconds));
            return button;
        });
        box.replaceChildren(...this.buttons);
        box.hidden = !this.buttons.length;
    }

    /**
     * Draws which parts the class watches most.
     */
    curve() {
        const svg = this.page.region('curve');
        const values = this.page.data.curve;
        svg.replaceChildren();
        svg.closest('.ocv-strip').classList.toggle('ocv-hascurve', values.length > 1);
        if (values.length < 2) {
            return;
        }
        const x = (i) => (1000 * i / (values.length - 1)).toFixed(1);
        const y = (value) => (38 - 34 * value / 100).toFixed(1);
        // The middle between two points as the turning point makes a soft line without values that nobody measured.
        let line = `M0,${y(values[0])}`;
        for (let i = 1; i < values.length; i++) {
            const middle = (Number(x(i - 1)) + Number(x(i))) / 2;
            line += ` C${middle},${y(values[i - 1])} ${middle},${y(values[i])} ${x(i)},${y(values[i])}`;
        }
        const path = document.createElementNS(SVG, 'path');
        path.setAttribute('d', `${line} L1000,40 L0,40 Z`);
        svg.append(path);
    }

    /**
     * Shows polls, questions and key moments.
     */
    async marks() {
        const box = this.page.region('marks');
        const {data} = this.page;
        const strings = await texts(['mark_poll', 'mark_question', 'mark_moment']);
        const most = Math.max(1, ...data.moments.map((moment) => moment.votes));
        const mark = (kind, seconds, title) => {
            const element = make('span', {'class': `ocv-mark ocv-mark-${kind}`, title: `${title} · ${clock(seconds)}`});
            element.style.insetInlineStart = `${100 * seconds / this.duration}%`;
            return element;
        };
        // Marks that would cover each other become one: 60 questions on a phone would be a solid line otherwise.
        const gap = 13 * this.duration / Math.max(1, box.clientWidth);
        const thin = (list) => {
            const groups = [];
            [...list].sort((a, b) => a.seconds - b.seconds).forEach((one) => {
                const last = groups[groups.length - 1];
                if (last && one.seconds - last[0].seconds < gap) {
                    last.push(one);
                } else {
                    groups.push([one]);
                }
            });
            return groups;
        };
        box.replaceChildren(
            ...thin(data.moments).map((group) => {
                const moment = group.reduce((best, one) => (one.votes > best.votes ? one : best));
                const element = mark('moment', moment.seconds, strings.mark_moment);
                element.style.opacity = 0.45 + 0.55 * moment.votes / most;
                return element;
            }),
            ...thin(data.questions || []).map((group) => {
                const element = mark('question', group[0].seconds, strings.mark_question);
                if (group.length > 1) {
                    element.title += ` (${group.length})`;
                    element.classList.add('ocv-markmany');
                }
                return element;
            }),
            ...data.polls.map((poll) => mark('poll', poll.seconds, strings.mark_poll)),
        );
    }

    /**
     * Notes a watched piece.
     *
     * @param {number} piece
     */
    see(piece) {
        this.counts[piece] = (this.counts[piece] || 0) + 1;
        this.paint();
    }

    /**
     * Draws the watched pieces.
     */
    paint() {
        const canvas = this.page.region('seen');
        const size = Math.ceil(this.duration / LENGTH);
        canvas.width = size;
        const context = canvas.getContext('2d');
        context.fillStyle = getComputedStyle(canvas).color;
        this.counts.forEach((count, i) => count && context.fillRect(i, 0, 1, 1));
    }

    /**
     * Shows the present position.
     *
     * @param {number} time
     */
    move(time) {
        this.page.region('clock').textContent = clock(time);
        this.page.region('now').style.insetInlineStart = `${Math.min(100, 100 * time / this.duration)}%`;
        this.parts.forEach((part) => {
            const share = Math.min(1, Math.max(0, (time - part.start) / Math.max(0.001, part.end - part.start)));
            part.fill.style.width = `${100 * share}%`;
        });
        this.buttons?.forEach((button, i) => {
            const chapter = this.page.data.chapters[i];
            const next = this.page.data.chapters[i + 1];
            const current = time >= chapter.seconds && (!next || time < next.seconds);
            if (current !== button.hasAttribute('aria-current')) {
                button.removeAttribute('aria-current');
                if (current) {
                    button.setAttribute('aria-current', 'true');
                }
                if (current && this.page.player.playing) {
                    // Only the row of chapters moves, never the page.
                    const row = button.parentElement;
                    row.scrollTo({left: button.offsetLeft - row.offsetLeft - 16, behavior: 'smooth'});
                }
            }
        });
    }
}
