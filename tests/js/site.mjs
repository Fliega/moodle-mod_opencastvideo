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
 * Pages of the activity for the tests, made from the real templates.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {mock} from 'node:test';
import {load, page, server, settle, stub, template, texts} from './kit/moodle.mjs';

const P = 'mod_opencastvideo_';
export const EVENT = 'lecture-1';

/** Requests to a web service of the plugin, only their arguments. */
export const sent = (name) => server.requests.filter((one) => one.name === P + name).map(({args}) => args);

/** Sets the answers of web services by their short names. */
export const answers = (list) => server.answers(Object.fromEntries(Object.entries(list).map(([name, value]) => [P + name, value])));

/** A page whose modules get texts with their placeholders, as Moodle gives them when no value is sent along. */
export const paper = (html) => {
    page(html);
    const getStrings = async(list) => list.map(({key}) => {
        if (!(key in texts)) {
            throw new Error(`The language file has no text "${key}"`);
        }
        return texts[key];
    });
    stub('core/str', {getStrings, getString: async(key) => (await getStrings([{key}]))[0]});
};

/** Lets time pass in steps, so that what is waiting for a timer can start the next one. */
export const pass = async(milliseconds, step = 1000) => {
    for (let gone = 0; gone < milliseconds; gone += step) {
        mock.timers.tick(Math.min(step, milliseconds - gone));
        await settle(3);
    }
};

/** Tries to leave the page. True if the browser would ask first. */
export const leaving = () => {
    const event = new Event('beforeunload', {cancelable: true});
    window.dispatchEvent(event);
    return event.defaultPrevented;
};

/** The player without Paella. A test moves the time with run(). */
export class FakePlayer {
    constructor() {
        Object.assign(this, {time: 0, playing: false, started: false, audio: null, listeners: {}, asked: [], problem: null});
        FakePlayer.last = this;
    }
    on(name, listener) {
        (this.listeners[name] ??= []).push(listener);
    }
    emit(name, value) {
        (this.listeners[name] ?? []).forEach((listener) => listener(value));
    }
    async play(time) {
        this.asked.push(time);
        if (this.problem) {
            throw this.problem;
        }
        this.started = this.playing = true;
        this.time = time ?? this.time;
    }
    async pause() {
        this.playing = false;
        this.emit('pause');
    }
    seek(time) {
        this.time = time;
    }
    focus() {
        this.focused = true;
    }
    async renew(data) {
        this.renewed = data;
    }
    async listen() {
        return undefined;
    }
    /** Plays for some seconds. */
    run(length, step = 1) {
        for (let gone = 0; gone < length; gone += step) {
            const before = this.time;
            this.time += step;
            this.emit('time', {time: this.time, before});
        }
    }
}

/** The studio with one video. */
export const openStudio = async(config = {}, context = {}) => {
    const all = {cmid: 7, eventid: EVENT, duration: 60, chapters: [], polls: [], viewurl: 'https://moodle.test/view', joins: true, maxsize: 1000000,
        extensions: ['mp4', 'mp3'], maxclips: 20, lang: 'en', ...config};
    paper(template('studio', {config: JSON.stringify(all), viewurl: all.viewurl, video: {title: 'p<0.05 & more'}, watchurl: 'https://moodle.test/view?id=7',
        embed: '<iframe></iframe>', canguest: true, maxdays: 30, guests: [{id: 5, label: 'A & B', title: 'x', until: 'Monday', uses: 0}],
        ai: {enabled: true, captions: true, provider: 'Mock', languages: [{code: 'en', name: 'English'}], texts: [
            {id: 31, type: 'summary', title: 'Summary', language: 'English', ready: true, content: 'Old text'},
        ]}, upload: null, ...context}));
    const root = document.querySelector('.ocv');
    await (await load('studio')).init(root);
    await settle();
    const find = (selector) => root.querySelector(selector);
    return {root, find, toast: () => find('[data-region="toast"]').textContent};
};

/** The page for watching. More answers of the server and its state count from the first request on. */
export const openWatch = async(data = {}, config = {}, more = {}, state = 'ok') => {
    const all = {cmid: 7, eventid: EVENT, time: -1, goal: 0, track: true, participate: true, answer: false, name: 'Anna', next: null,
        watchurl: 'https://moodle.test/view?id=7', ...config};
    const video = {id: EVENT, title: 'p<0.05 & more', status: 'ready', duration: 60, manifest: {metadata: {preview: ''}}, audio: null, hasvideo: true,
        chapters: [], position: 0, watched: '', percent: 0, polls: [], moments: [], curve: [], summary: null, cards: [], ...data};
    paper(template('watch', {config: JSON.stringify(all), participate: true, qa: true, moments: true, silence: true,
        video: {ready: true, title: video.title, percent: 0, goal: all.goal}}));
    stub('mod_opencastvideo/player', {default: FakePlayer});
    answers({get_video: {json: JSON.stringify(video)}, get_transcript: {cues: [], languages: [], slides: []}, get_notes: [], get_questions: [],
        save_progress: {percent: 10, overall: 10}, ...more});
    server.state = state;
    const root = document.querySelector('.ocv');
    // A server that hangs would hold the test here.
    (await load('watch')).init(root);
    await settle(30);
    const find = (selector) => root.querySelector(selector);
    return {root, find, player: FakePlayer.last, toast: () => find('[data-region="toast"]').textContent, pane: (name) => find(`[data-pane="${name}"]`)};
};
