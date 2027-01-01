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
 * Page where a video is watched.
 *
 * @module     mod_opencastvideo/watch
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import Player from 'mod_opencastvideo/player';
import Progress from 'mod_opencastvideo/progress';
import Strip from 'mod_opencastvideo/strip';
import {call} from 'mod_opencastvideo/repository';
import {explain, isLoggedOut, report} from 'mod_opencastvideo/fault';
import {init as initPanel} from 'mod_opencastvideo/panel';
import {init as initPolls} from 'mod_opencastvideo/polls';
import {clock, copy, fill, icon, make, readingTime, remember, texts} from 'mod_opencastvideo/util';

/** Shortest pause that is skipped, in milliseconds. */
const PAUSE = 15000;

const KEYS = [
    'resumefrom', 'startover', 'skipped', 'linkcopied', 'error_play', 'tryagain', 'momentadded', 'momentremoved',
    'upnext', 'playnext', 'watchagain', 'finishedvideo', 'notsaved', 'savedagain', 'loggedout',
    'goalreached', 'listening',
];

/**
 * Everything that the parts of the page share.
 */
class Page {
    /**
     * @param {HTMLElement} root
     * @param {object} config
     * @param {object} data
     * @param {object} strings
     */
    constructor(root, config, data, strings) {
        this.root = root;
        this.config = config;
        this.data = data;
        this.strings = strings;
        this.player = new Player(this.region('player'), data);
        this.renewed = 0;
        this.gaps = [];
    }

    /**
     * Part of the page.
     *
     * @param {string} name
     * @returns {HTMLElement|null}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Button of the page.
     *
     * @param {string} name
     * @returns {HTMLElement|null}
     */
    button(name) {
        return this.root.querySelector(`[data-action="${name}"]`);
    }

    /**
     * Calls a web service for this video.
     *
     * @param {string} name
     * @param {object} args
     * @returns {Promise}
     */
    call(name, args = {}) {
        return call(name, {cmid: this.config.cmid, eventid: this.data.id, ...args});
    }

    /**
     * Shows a short message on the video.
     *
     * @param {string} text
     */
    toast(text) {
        const toast = this.region('toast');
        toast.textContent = text;
        toast.classList.add('ocv-shown');
        window.clearTimeout(this.toastTimer);
        this.toastTimer = window.setTimeout(() => toast.classList.remove('ocv-shown'), readingTime(text));
    }

    /**
     * Tells that something did not work.
     *
     * @param {Error} error
     * @param {boolean} written Whether somebody has typed what was sent
     */
    fail(error, written = false) {
        report(error, (text) => this.toast(text), written);
    }

    /**
     * Shows a card over the video, or takes it away.
     *
     * @param {HTMLElement|null} card
     */
    overlay(card) {
        const overlay = this.region('overlay');
        overlay.replaceChildren(...(card ? [card] : []));
        overlay.hidden = !card;
        overlay.closest('.ocv-stage').classList.toggle('ocv-covered', Boolean(card));
    }

    /**
     * Plays from a position. Every link to a time ends up here.
     *
     * @param {number|null} time
     */
    async play(time = null) {
        const pending = new Pending('mod_opencastvideo/play');
        const poster = this.region('poster');
        this.overlay(null);
        poster.classList.add('ocv-busy');
        try {
            await this.player.play(time);
            const focused = poster.contains(document.activeElement);
            poster.hidden = true;
            if (focused) {
                // The button is gone. Who uses the keyboard goes on with the buttons of the player.
                this.player.focus();
            }
        } catch (error) {
            if (error.name === 'NotAllowedError') {
                // The browser wants another click. The player is loaded now and has its own button.
                poster.hidden = true;
            } else if (error.name !== 'AbortError') {
                window.console.warn(error);
                this.fault();
            }
        } finally {
            poster.classList.remove('ocv-busy');
            pending.resolve();
        }
    }

    /**
     * Gets new addresses when a file cannot be read, and says so if that does not help.
     *
     * @param {string} reason Why this cannot work any more
     */
    async fault(reason = '') {
        const now = Date.now();
        if (reason || this.config.offline || now - this.renewed < 60000) {
            const again = make('button', {type: 'button', 'class': 'btn btn-light', text: this.strings.tryagain});
            again.addEventListener('click', () => {
                this.renewed = 0;
                this.overlay(null);
                if (reason || this.config.offline) {
                    window.location.reload();
                } else {
                    this.fault();
                }
            });
            this.overlay(make('div', {'class': 'ocv-card', role: 'alert'}, [
                make('p', {text: reason || this.strings.error_play}),
                again,
            ]));
            return;
        }
        this.renewed = now;
        try {
            const {json} = await this.call('get_video');
            const data = JSON.parse(json);
            if (data.status !== 'ready') {
                throw new Error(data.status);
            }
            await this.player.renew(data);
            this.region('poster').hidden = true;
        } catch (error) {
            window.console.warn(error);
            this.fault(isLoggedOut(error) ? await explain(error) : '');
        }
    }
}

/**
 * Offers to go on where the person has stopped.
 *
 * @param {Page} page
 */
const setUpStart = (page) => {
    const {config, data, strings} = page;
    let start = null;
    if (config.time >= 0) {
        start = Math.min(config.time, Math.max(0, data.duration - 1));
    } else if (data.position > 5 && data.position < data.duration - 10) {
        start = data.position;
    }
    page.button('play').addEventListener('click', () => page.play(start));
    page.region('poster').querySelector('img')?.addEventListener('click', () => page.play(start));
    if (start) {
        const box = page.region('resume');
        const again = make('button', {type: 'button', 'class': 'ocv-chip', text: strings.startover});
        again.addEventListener('click', () => page.play(0));
        const go = make('button', {type: 'button', 'class': 'ocv-chip ocv-chipmain'}, [
            icon('play'),
            make('span', {text: fill(strings.resumefrom, clock(start))}),
        ]);
        go.addEventListener('click', () => page.play(start));
        box.append(go, again);
        box.hidden = false;
    }
};

/**
 * Skips long pauses between two sentences.
 *
 * @param {Page} page
 * @param {Array} cues
 */
const setUpSilence = (page, cues) => {
    const button = page.button('silence');
    if (!button) {
        return;
    }
    let end = 0;
    cues.forEach((cue) => {
        if (cue.start - end >= PAUSE && end > 0) {
            page.gaps.push({start: end / 1000 + 1, end: cue.start / 1000 - 1});
        }
        end = Math.max(end, cue.end);
    });
    if (!page.gaps.length) {
        return;
    }
    button.hidden = false;
    let on = remember('silence') === '1';
    const show = () => button.setAttribute('aria-pressed', on);
    show();
    button.addEventListener('click', () => {
        on = !on;
        remember('silence', on ? '1' : '0');
        show();
    });
    page.player.on('time', ({time}) => {
        const gap = on && page.player.playing && page.gaps.find((one) => time >= one.start && time < one.end - 2);
        if (gap) {
            page.player.seek(gap.end);
            page.toast(fill(page.strings.skipped, Math.round(gap.end - time)));
        }
    });
};

/**
 * Button for listening without a picture.
 *
 * @param {Page} page
 */
const setUpAudio = (page) => {
    const button = page.button('audio');
    const {player, data} = page;
    player.on('mode', (audio) => {
        page.region('stage').classList.toggle('ocv-listening', Boolean(audio));
        page.region('listen')?.remove();
        button?.setAttribute('aria-pressed', Boolean(audio));
        if (audio) {
            page.region('poster').hidden = true;
            page.region('stage').append(make('div', {'class': 'ocv-listen', 'data-region': 'listen'}, [
                make('img', {src: data.manifest.metadata.preview, alt: ''}),
                make('p', {}, [icon('headphones'), make('span', {text: page.strings.listening})]),
                audio,
            ]));
        }
    });
    if (!button || !data.audio || !data.hasvideo) {
        return;
    }
    button.hidden = false;
    button.addEventListener('click', async() => {
        button.disabled = true;
        try {
            const on = !player.audio;
            const first = !player.started;
            await player.listen(on);
            if (on && first) {
                await page.play(data.position > 5 ? data.position : null);
            }
        } catch (error) {
            page.fault();
        } finally {
            button.disabled = false;
        }
    });
};

/**
 * Button that copies a link to this second, for the feedback of a quiz for example.
 *
 * @param {Page} page
 */
const setUpLink = (page) => {
    page.button('link')?.addEventListener('click', async() => {
        const url = new URL(page.config.watchurl);
        url.searchParams.set('t', Math.floor(page.player.time));
        const done = await copy(url.href);
        page.toast(done ? fill(page.strings.linkcopied, clock(page.player.time)) : url.href);
    });
};

/**
 * Button for key moments.
 *
 * @param {Page} page
 * @param {Strip} strip
 */
const setUpMoments = (page, strip) => {
    const button = page.button('moment');
    if (!button) {
        return;
    }
    const show = () => {
        const {time} = page.player;
        button.setAttribute(
            'aria-pressed',
            page.data.moments.some((one) => one.own && time >= one.seconds && time < one.seconds + 30)
        );
    };
    page.player.on('time', show);
    button.addEventListener('click', async() => {
        button.disabled = true;
        try {
            const {marked, moments} = await page.call('toggle_moment', {seconds: Math.floor(page.player.time)});
            page.data.moments = moments;
            strip.marks();
            show();
            page.toast(marked ? page.strings.momentadded : page.strings.momentremoved);
        } catch (error) {
            page.fail(error);
        } finally {
            button.disabled = false;
        }
    });
};

/**
 * Card at the end of the video.
 *
 * @param {Page} page
 */
const setUpEnd = (page) => {
    page.player.on('ended', () => {
        const {strings, config} = page;
        const again = make('button', {type: 'button', 'class': 'btn btn-outline-light', text: strings.watchagain});
        again.addEventListener('click', () => page.play(0));
        page.overlay(make('div', {'class': 'ocv-card'}, [
            make('small', {text: config.next ? strings.upnext : strings.finishedvideo}),
            make('strong', {text: config.next ? config.next.title : page.data.title}),
            make('div', {'class': 'ocv-cardactions'}, [
                config.next ? make('a', {'class': 'btn btn-light', href: config.next.url}, [
                    icon('play'),
                    make('span', {text: ` ${strings.playnext}`}),
                ]) : null,
                again,
            ]),
        ]));
    });
};

/**
 * Starts the page.
 *
 * @param {HTMLElement} root
 * @param {object|null} given Data that came with the page, for guests who cannot use web services
 */
export const init = async(root, given = null) => {
    const pending = new Pending('mod_opencastvideo/watch');
    try {
        const config = JSON.parse(root.dataset.config);
        const [answer, strings] = await Promise.all([
            given ? null : call('get_video', {cmid: config.cmid, eventid: config.eventid}),
            texts(KEYS),
        ]);
        const data = {
            position: 0,
            watched: '',
            polls: [],
            moments: [],
            curve: [],
            cards: [],
            ...(given || JSON.parse(answer.json)),
        };
        if (data.status !== 'ready') {
            // The state has changed since the page was made.
            window.location.reload();
            return;
        }
        const page = new Page(root, config, data, strings);
        page.player.on('error', () => page.fault());
        const strip = new Strip(page);
        setUpStart(page);
        setUpAudio(page);
        setUpLink(page);
        setUpMoments(page, strip);
        setUpEnd(page);
        if (config.participate) {
            initPolls(page);
        }
        if (config.track) {
            new Progress(page, strip).start();
        }
        root.classList.add('ocv-ready');
        const cues = await initPanel(page);
        setUpSilence(page, cues);
    } catch (error) {
        const poster = root.querySelector('[data-region="poster"]');
        const text = await explain(error);
        poster.classList.add('ocv-broken');
        poster.querySelector('.ocv-posteractions').replaceChildren(make('p', {role: 'alert', text: text || error.message}));
        window.console.warn(error);
    } finally {
        pending.resolve();
    }
};
