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
 * Panel beside the player: transcript, slides, summary, notes and questions.
 *
 * @module     mod_opencastvideo/panel
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {init as initNotes} from 'mod_opencastvideo/notes';
import {init as initQuestions} from 'mod_opencastvideo/questions';
import {clock, fill, highlight, icon, make, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'searchtranscript', 'nocaptions', 'nohits', 'hits', 'backtonow', 'captionlanguage', 'slideat', 'keypoints', 'cards',
    'showanswer', 'cardcount', 'previouscard', 'nextcard', 'aiwritten', 'loadfailed', 'tryagain',
];

/**
 * Makes the tabs work with mouse and keyboard.
 *
 * @param {object} page
 */
const setUpTabs = (page) => {
    const {root} = page;
    const list = root.querySelector('[role="tablist"]');
    const tabs = [...list.querySelectorAll('[role="tab"]')];
    page.openTab = (name, focus = false) => {
        tabs.forEach((tab) => {
            const open = tab.dataset.tab === name;
            tab.setAttribute('aria-selected', open);
            tab.tabIndex = open ? 0 : -1;
            root.querySelector(`[data-pane="${tab.dataset.tab}"]`).hidden = !open;
            if (open && focus) {
                tab.focus();
            }
        });
        page.root.dispatchEvent(new CustomEvent('ocv-tab', {detail: name}));
    };
    page.showTab = (name) => {
        root.querySelector(`[data-tab="${name}"]`).hidden = false;
    };
    list.addEventListener('click', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (tab) {
            page.openTab(tab.dataset.tab);
        }
    });
    list.addEventListener('keydown', (event) => {
        const visible = tabs.filter((tab) => !tab.hidden);
        const now = visible.indexOf(document.activeElement);
        const back = root.dir === 'rtl' || document.dir === 'rtl' ? 'ArrowRight' : 'ArrowLeft';
        const forward = back === 'ArrowLeft' ? 'ArrowRight' : 'ArrowLeft';
        const goals = {[back]: now - 1, [forward]: now + 1, Home: 0, End: visible.length - 1};
        if (now >= 0 && event.key in goals) {
            event.preventDefault();
            page.openTab(visible[(goals[event.key] + visible.length) % visible.length].dataset.tab, true);
        }
    });
};

/**
 * Transcript that follows the video, can be searched, and jumps to every sentence.
 */
class Transcript {
    /**
     * @param {object} page
     * @param {HTMLElement} pane
     * @param {object} strings
     */
    constructor(page, pane, strings) {
        this.page = page;
        this.strings = strings;
        this.follow = true;
        this.now = -1;
        this.search = make('input', {
            type: 'search', 'class': 'form-control', placeholder: strings.searchtranscript, 'aria-label': strings.searchtranscript,
        });
        this.info = make('div', {'class': 'ocv-info', role: 'status'});
        this.language = make('select', {'class': 'form-control form-select', 'aria-label': strings.captionlanguage, hidden: true});
        this.list = make('div', {'class': 'ocv-cues'});
        this.back = make('button', {type: 'button', 'class': 'ocv-back', hidden: true}, [
            icon('location-crosshairs'), make('span', {text: strings.backtonow}),
        ]);
        pane.replaceChildren(
            make('div', {'class': 'ocv-panehead'}, [make(
                'div',
                {'class': 'ocv-searchbox'},
                [icon('magnifying-glass'), this.search]
            ),
                this.language]),
            this.info,
            this.list,
            this.back,
        );
        this.search.addEventListener('input', () => this.filter());
        this.language.addEventListener('change', async() => {
            try {
                await this.load(this.language.value);
            } catch (error) {
                this.language.value = this.lang;
                this.page.fail(error);
            }
        });
        this.list.addEventListener('click', (event) => {
            const cue = event.target.closest('[data-start]');
            if (cue) {
                this.setFollow(true);
                this.page.play(Number(cue.dataset.start) / 1000);
            }
        });
        // Scrolling by hand means that somebody reads elsewhere. Then the list must not jump.
        ['wheel', 'touchmove'].forEach((name) => this.list.addEventListener(name, () => {
            if (this.page.player.playing) {
                this.setFollow(false);
            }
        }, {passive: true}));
        this.back.addEventListener('click', () => {
            this.search.value = '';
            this.filter();
            this.setFollow(true);
        });
        page.player.on('time', ({time}) => this.move(time * 1000));
    }

    /**
     * Follows the video, or stays.
     *
     * @param {boolean} on
     */
    setFollow(on) {
        this.follow = on;
        this.back.hidden = on;
        if (on) {
            this.scroll();
        }
    }

    /**
     * Loads a language.
     *
     * @param {string} lang
     * @returns {Promise<object>}
     */
    async load(lang = '') {
        const number = this.latest = (this.latest || 0) + 1;
        const answer = await this.page.call('get_transcript', {lang});
        if (number !== this.latest) {
            // Another language was chosen while this answer was on its way.
            return answer;
        }
        this.lang = answer.lang;
        this.language.replaceChildren(...answer.languages.map((one) => (
            make('option', {value: one.code, text: one.name, selected: one.code === answer.lang})
        )));
        this.language.hidden = answer.languages.length < 2;
        this.show(answer.cues);
        return answer;
    }

    /**
     * Shows the sentences.
     *
     * @param {Array} cues
     */
    show(cues) {
        this.cues = cues;
        this.now = -1;
        this.rows = cues.map((cue) => make('button', {type: 'button', 'class': 'ocv-cue', 'data-start': cue.start}, [
            make('span', {'class': 'ocv-time', text: clock(cue.start / 1000)}),
            make('span', {'class': 'ocv-cuetext', text: cue.text}),
        ]));
        this.list.replaceChildren(...(this.rows.length ? this.rows : [
            make('p', {'class': 'ocv-nothing', text: this.strings.nocaptions}),
        ]));
        this.search.closest('.ocv-panehead').hidden = !this.rows.length;
        this.filter();
    }

    /**
     * Shows only sentences with all searched words.
     */
    filter() {
        const words = this.search.value.toLowerCase().split(/\s+/).filter(Boolean);
        let hits = 0;
        this.rows.forEach((row, i) => {
            const {text} = this.cues[i];
            const low = text.toLowerCase();
            const hit = words.every((word) => low.includes(word));
            row.hidden = !hit;
            hits += hit ? 1 : 0;
            row.lastElementChild.replaceChildren(...highlight(text, hit ? words : []));
        });
        this.searching = words.length > 0;
        const result = hits ? fill(this.strings.hits, hits) : this.strings.nohits;
        this.info.textContent = words.length ? result : '';
    }

    /**
     * Marks the present sentence.
     *
     * @param {number} time Milliseconds
     */
    move(time) {
        if (!this.rows?.length) {
            return;
        }
        let i = this.now;
        if (i < 0 || time < this.cues[i].start || (this.cues[i + 1] && time >= this.cues[i + 1].start)) {
            i = this.cues.findLastIndex ? this.cues.findLastIndex((cue) => cue.start <= time)
                : this.cues.filter((cue) => cue.start <= time).length - 1;
        }
        if (i !== this.now) {
            this.rows[this.now]?.removeAttribute('aria-current');
            this.now = i;
            this.rows[i]?.setAttribute('aria-current', 'true');
            this.scroll();
        }
    }

    /**
     * Brings the present sentence into the middle of the list. The page itself never moves.
     */
    scroll() {
        const row = this.rows?.[this.now];
        if (this.follow && !this.searching && row && this.list.offsetParent) {
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const top = row.offsetTop - this.list.offsetTop - this.list.clientHeight / 2 + row.clientHeight / 2;
            this.list.scrollTo({top, behavior: calm ? 'auto' : 'smooth'});
        }
    }
}

/**
 * Pictures of all slides.
 *
 * @param {object} page
 * @param {HTMLElement} pane
 * @param {Array} slides
 * @param {object} strings
 */
const setUpSlides = (page, pane, slides, strings) => {
    if (!slides.length) {
        return;
    }
    page.showTab('slides');
    const cards = slides.map((slide) => {
        const time = clock(slide.start / 1000);
        const card = make('button', {type: 'button', 'class': 'ocv-slide'}, [
            make('img', {src: slide.url, alt: fill(strings.slideat, time), loading: 'lazy'}),
            make('span', {'class': 'ocv-time', text: time}),
            slide.text ? make('span', {'class': 'ocv-slidetext', text: slide.text}) : null,
        ]);
        card.addEventListener('click', () => page.play(slide.start / 1000));
        return card;
    });
    pane.replaceChildren(make('div', {'class': 'ocv-slides'}, cards));
    page.player.on('time', ({time}) => {
        const now = slides.filter((slide) => slide.start <= time * 1000).length - 1;
        cards.forEach((card, i) => {
            if (i === now) {
                card.setAttribute('aria-current', 'true');
            } else {
                card.removeAttribute('aria-current');
            }
        });
    });
};

/**
 * Cards for learning.
 *
 * @param {Array} cards
 * @param {object} strings
 * @returns {HTMLElement}
 */
const buildCards = (cards, strings) => {
    let now = 0;
    const count = make('span', {'class': 'ocv-info', 'aria-live': 'polite'});
    const question = make('strong');
    const answer = make('p', {hidden: true});
    const flip = make('button', {type: 'button', 'class': 'btn btn-secondary btn-sm', text: strings.showanswer});
    const show = (step) => {
        now = (now + step + cards.length) % cards.length;
        question.textContent = cards[now].question;
        answer.textContent = cards[now].answer;
        answer.hidden = true;
        flip.hidden = false;
        count.textContent = fill(strings.cardcount, {now: now + 1, all: cards.length});
    };
    const step = (label, sign, move) => {
        const button = make('button', {type: 'button', 'class': 'btn btn-link btn-sm', 'aria-label': label}, [icon(sign)]);
        button.addEventListener('click', () => show(move));
        return button;
    };
    flip.addEventListener('click', () => {
        answer.hidden = false;
        flip.hidden = true;
    });
    show(0);
    return make('section', {}, [
        make('h3', {text: strings.cards}),
        make('div', {'class': 'ocv-flash'}, [question, answer, flip]),
        make('div', {'class': 'ocv-flashnav'}, [
            step(strings.previouscard, 'chevron-left', -1), count, step(strings.nextcard, 'chevron-right', 1),
        ]),
    ]);
};

/**
 * Summary that a teacher has released.
 *
 * @param {object} page
 * @param {HTMLElement} pane
 * @param {object} strings
 */
const setUpSummary = (page, pane, strings) => {
    const {summary, cards} = page.data;
    if (!summary && !cards.length) {
        return;
    }
    page.showTab('summary');
    const points = (summary?.points || []).map((point) => {
        const button = make('button', {type: 'button', 'class': 'ocv-cue'}, [
            make('span', {'class': 'ocv-time', text: clock(point.seconds)}),
            make('span', {'class': 'ocv-cuetext', text: point.text}),
        ]);
        button.addEventListener('click', () => page.play(point.seconds));
        return button;
    });
    pane.replaceChildren(make('div', {'class': 'ocv-summary'}, [
        summary ? make('p', {text: summary.overview}) : null,
        points.length ? make('section', {}, [make('h3', {text: strings.keypoints}), ...points]) : null,
        cards.length ? buildCards(cards, strings) : null,
        make('small', {'class': 'ocv-info', text: strings.aiwritten}),
    ]));
};

/**
 * Starts the panel.
 *
 * @param {object} page
 * @returns {Promise<Array>} Sentences of the transcript
 */
export const init = async(page) => {
    const {root} = page;
    const pane = (name) => root.querySelector(`[data-pane="${name}"]`);
    if (!pane('transcript')) {
        return [];
    }
    const strings = await texts(KEYS);
    setUpTabs(page);
    setUpSummary(page, pane('summary'), strings);
    if (pane('notes')) {
        initNotes(page, pane('notes'));
    }
    if (pane('questions')) {
        initQuestions(page, pane('questions'));
    }
    const transcript = new Transcript(page, pane('transcript'), strings);
    const load = async() => {
        try {
            const answer = await transcript.load();
            setUpSlides(page, pane('slides'), answer.slides, strings);
            const other = root.querySelector('[data-tab]:not([data-tab="transcript"]):not([hidden])');
            if (!answer.languages.length && other) {
                // Nobody should have to look at an empty transcript first.
                page.openTab(other.dataset.tab);
                root.querySelector('[data-tab="transcript"]').hidden = true;
            }
            return answer.cues;
        } catch (error) {
            window.console.warn(error);
            const again = make('button', {type: 'button', 'class': 'btn btn-secondary btn-sm', text: strings.tryagain});
            again.addEventListener('click', load);
            transcript.list.replaceChildren(make('div', {'class': 'ocv-nothing', role: 'alert'}, [
                make('p', {text: strings.loadfailed}), again,
            ]));
            return [];
        }
    };
    const cues = await load();
    const place = window.location.hash.match(/^#question-(\d+)$/);
    if (place && pane('questions')) {
        page.openTab('questions');
    }
    return cues;
};
