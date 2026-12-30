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
 * Notes which parts were watched and sends them to Moodle.
 *
 * @module     mod_opencastvideo/progress
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {LOGGEDOUT, saveProgress} from 'mod_opencastvideo/repository';
import {fill} from 'mod_opencastvideo/util';

/** Seconds of one piece. The server uses the same length. */
const LENGTH = 10;
/** Milliseconds between two reports. */
const INTERVAL = 20000;
/** Reports that may fail before the person is told. */
const FAILURES = 3;

export default class Progress {
    /**
     * @param {object} page
     * @param {object} strip
     */
    constructor(page, strip) {
        this.page = page;
        this.strip = strip;
        this.seen = {};
        this.waiting = new Set();
        this.failures = 0;
        this.told = false;
        this.loggedout = false;
        this.busy = false;
        this.reached = false;
    }

    /**
     * Starts to listen.
     */
    start() {
        const {player} = this.page;
        player.on('time', ({time, before}) => this.count(before, time));
        player.on('pause', () => this.send());
        player.on('ended', () => this.send());
        // After a fault the page tries again, also when the video has stopped in the meantime.
        window.setInterval(() => (player.playing || (this.failures && !this.loggedout)) && this.send(), INTERVAL);
        window.addEventListener('online', () => this.failures && this.send());
        // Phones do not send another event when an app is closed.
        document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && this.send());
    }

    /**
     * Adds the time between two positions to its piece. A piece counts when half of it was played.
     *
     * @param {number} from
     * @param {number} to
     */
    count(from, to) {
        const step = to - from;
        if (!this.page.player.playing || step <= 0 || step > 3) {
            // This was a jump.
            return;
        }
        const piece = Math.floor(from / LENGTH);
        const size = Math.min(LENGTH, this.page.data.duration - piece * LENGTH);
        this.seen[piece] = (this.seen[piece] || 0) + step;
        if (this.seen[piece] >= size / 2) {
            // The other half brings this back to zero, so the next time counts again.
            this.seen[piece] = -size / 2;
            this.waiting.add(piece);
            this.strip.see(piece);
        }
    }

    /**
     * Sends what has not been sent.
     */
    async send() {
        const {player, config, data} = this.page;
        if (this.busy || !player.started) {
            return;
        }
        const pieces = [...this.waiting].slice(0, 200);
        this.busy = true;
        try {
            const answer = await saveProgress({
                cmid: config.cmid,
                eventid: data.id,
                position: Math.floor(player.time),
                pieces,
            });
            pieces.forEach((piece) => this.waiting.delete(piece));
            if (this.told) {
                this.page.toast(this.page.strings.savedagain);
            }
            this.failures = 0;
            this.told = false;
            this.show(answer.overall);
        } catch (error) {
            // The pieces stay and go with the next report.
            this.failures++;
            this.loggedout = LOGGEDOUT.includes(error.errorcode);
            // Who has stopped the video may close the page next, and a new login needs the person: both cannot wait.
            if (!this.told && (this.failures >= FAILURES || this.loggedout || !player.playing)) {
                this.told = true;
                this.page.toast(this.loggedout ? this.page.strings.loggedout : this.page.strings.notsaved);
            }
        } finally {
            this.busy = false;
        }
    }

    /**
     * Shows the watched share.
     *
     * @param {number} percent
     */
    show(percent) {
        const box = this.page.region('overall');
        if (!box) {
            return;
        }
        const before = Number(this.page.region('percent').textContent);
        const goal = Number(box.dataset.goal);
        this.page.region('percent').textContent = percent;
        box.querySelector('.ocv-ring').setAttribute('stroke-dasharray', `${percent} 100`);
        if (goal && before < goal && percent >= goal && !this.reached) {
            this.reached = true;
            box.classList.add('ocv-reached');
            this.page.toast(fill(this.page.strings.goalreached, goal));
        }
    }
}
