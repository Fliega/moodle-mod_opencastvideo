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
 * The player around Paella, and the search for a video in the form of the activity.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {answers, paper, sent} from './site.mjs';

const VIDEO = {id: 'lecture-1', title: 'Lecture', hasvideo: true, audio: null, manifest: {metadata: {preview: '/a.jpg'}, streams: [{content: 'presenter'}]}};

/** Paella as far as the player uses it. */
class Paella {
    static all = [];
    static broken = false;
    constructor(element, options) {
        Object.assign(this, {element, options, events: {}, moved: [], played: 0, unloaded: false});
        this.videoContainer = {setCurrentTime: async(time) => this.moved.push(time)};
        Paella.all.push(this);
    }
    addCustomPluginIcon() {
        return undefined;
    }
    addDictionary() {
        return undefined;
    }
    async loadManifest() {
        if (Paella.broken) {
            throw new Error('403');
        }
        this.manifest = await this.options.loadVideoManifest();
    }
    async loadPlayer() {
        return undefined;
    }
    bindEvent(name, listener) {
        this.events[name] = listener;
    }
    async play() {
        this.played++;
        this.events.play();
    }
    async pause() {
        this.events.pause();
    }
    async unload() {
        this.unloaded = true;
    }
}

const open = async(data = {}) => {
    paper('<div id="player"></div>');
    Paella.all = [];
    Paella.broken = false;
    const Player = (await load('player')).default;
    const player = new Player(document.getElementById('player'), {...VIDEO, ...data});
    const script = () => document.head.querySelectorAll('script');
    /** The files of the player arrive, or do not. */
    const arrive = async(good = true) => {
        await settle();
        const last = [...script()].at(-1);
        if (good) {
            window.ModOpencastvideoPaella = {Paella, plugins: [], Events: {PLAY: 'play', PAUSE: 'pause', TIMEUPDATE: 'time', SEEK: 'seek', ENDED: 'ended'}};
            last.onload();
        } else {
            last.onerror();
        }
        await settle();
    };
    return {player, script, arrive};
};

test('two clicks load the player once', async() => {
    const {player, script, arrive} = await open();
    player.play(10);
    player.play(20);
    await arrive();
    assert.deepEqual([script().length, Paella.all.length, Paella.all[0].moved, player.playing], [1, 1, [10, 20], true]);
});

test('files of the player that do not arrive are asked for again at the next click', async() => {
    const {player, script, arrive} = await open();
    const first = player.play().catch((error) => error);
    await arrive(false);
    assert.ok(await first instanceof Error);
    const second = player.play(5);
    await arrive();
    await second;
    assert.deepEqual([script().length, player.playing, Paella.all[0].moved], [2, true, [5]]);
});

test('a player that cannot read the video leaves nothing behind, and new addresses go on at the same place', async() => {
    const {player, arrive} = await open();
    Paella.broken = true;
    const first = player.play().catch((error) => error);
    await arrive();
    assert.equal((await first).message, '403');
    assert.equal(player.paella, null);
    Paella.broken = false;
    await player.play(0);
    const old = player.paella;
    old.events.time({currentTime: 31});
    await player.renew({...VIDEO, manifest: {...VIDEO.manifest, id: 'new'}});
    assert.deepEqual([old.unloaded, player.paella === old, player.paella.moved, player.paella.manifest.id], [true, false, [31], 'new']);
});

test('a search in the form shows titles as text, and the reason when there is no answer', async() => {
    paper('<select id="source" data-courseid="4" data-type="video"></select>');
    const {transport, processResults} = await load('source');
    const got = [];
    const search = () => transport('#source', 'p<0.05', (list) => got.push(list), (error) => got.push(error.message));
    answers({find_sources: [{value: 'a', label: '<img src=x onerror=alert(1)> & more', note: '<b>1</b>'}]});
    await search();
    assert.deepEqual(sent('find_sources'), [{courseid: 4, type: 'video', query: 'p<0.05'}]);
    const [{label}] = processResults('#source', got[0]);
    const box = document.createElement('div');
    box.innerHTML = label;
    assert.deepEqual([box.textContent, box.querySelector('img'), box.querySelector('b')], ['<img src=x onerror=alert(1)> & more <b>1</b>', null, null]);
    server.state = 'down';
    await search();
    server.state = 'loggedout';
    await search();
    server.state = 'ok';
    answers({find_sources: refusal('error_opencastdown', 'Opencast does not answer')});
    await search();
    assert.deepEqual(got.slice(1), [texts.noanswer, texts.nologin, 'Opencast does not answer']);
    assert.deepEqual(seen.signin, []);
});
