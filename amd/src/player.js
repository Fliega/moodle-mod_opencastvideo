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
 * The player. It hides whether Paella Player shows a video or an audio element plays the sound only.
 *
 * @module     mod_opencastvideo/player
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Config from 'core/config';

const FOLDER = '/mod/opencastvideo/thirdparty/paella/';
const SKIP = 10;
let bundle = null;

/**
 * Loads Paella Player once.
 *
 * @returns {Promise<object>}
 */
const loadBundle = () => {
    bundle ??= new Promise((resolve, reject) => {
        const version = Config.jsrev > 0 ? `?v=${Config.jsrev}` : '';
        const style = document.createElement('link');
        style.rel = 'stylesheet';
        style.href = `${Config.wwwroot}${FOLDER}paella.css${version}`;
        document.head.append(style);
        const script = document.createElement('script');
        script.src = `${Config.wwwroot}${FOLDER}paella.js${version}`;
        script.onload = () => resolve(window.ModOpencastvideoPaella);
        script.onerror = () => {
            bundle = null;
            reject(new Error('The player could not be loaded'));
        };
        document.head.append(script);
    });
    return bundle;
};

/**
 * Picture of the buttons that skip. The pictures of Paella always say 30 seconds.
 *
 * @param {boolean} back
 * @returns {string}
 */
const skipIcon = (back) => `<svg viewBox="0 0 24 24" width="100%" height="100%" fill="currentColor">
    <g${back ? ' transform="matrix(-1 0 0 1 24 0)"' : ''}>
    <path d="M12 5V1.5l5.5 4.5-5.5 4.5V7a6.8 6.8 0 1 0 6.8 6.8h2A8.8 8.8 0 1 1 12 5Z"/></g>
    <text x="12" y="16.7" text-anchor="middle" font-size="7.5" font-weight="700">${SKIP}</text></svg>`;

/**
 * Settings of Paella Player for the streams of a video.
 *
 * @param {object} manifest
 * @param {boolean} small Whether there is little space
 * @returns {object}
 */
const buildConfig = (manifest, small) => {
    const contents = manifest.streams.map((stream) => stream.content);
    const single = contents.map((content) => ({id: content, content: [content], icon: '', title: content}));
    const pairs = [];
    contents.forEach((first, i) => contents.slice(i + 1).forEach((second) => {
        pairs.push({id: `${first}-${second}`, content: [first, second], icon: '', title: `${first} + ${second}`});
    }));
    const button = (side, order, more = {}) => ({enabled: true, side, order, ...more});
    return {
        logLevel: 'DISABLED',
        ui: {hideUITimer: 3000},
        progressIndicator: {inlineMode: false, showPreview: true, showHoverTime: true, visible: true},
        videoContainer: {overPlaybackBar: false, restorePlaybackRate: true, restoreVolume: true, restoreLastLayout: !small},
        defaultLayout: small || !pairs.length ? contents[contents.length - 1] : pairs[0].id,
        plugins: {
            'es.upv.paella.singleVideo': {enabled: true, validContent: single, dualVideoContentIds: pairs.map((pair) => pair.id)},
            'es.upv.paella.dualVideo': {enabled: pairs.length > 0, validContent: pairs},
            'es.upv.paella.videoCanvas': {enabled: true, order: 1},
            'es.upv.paella.audioCanvas': {enabled: true, order: 2},
            'es.upv.paella.hlsVideoFormat': {enabled: true, order: 0, corsConfig: {withCredentials: false}},
            'es.upv.paella.mp4MultiQualityVideoFormat': {enabled: true, order: 1, crossOrigin: false},
            'es.upv.paella.localStorageDataPlugin': {enabled: true, order: 0, context: ['default', 'preferences']},
            'es.upv.paella.vttManifestCaptionsPlugin': {enabled: true},
            'es.upv.paella.playPauseButton': button('left', 1),
            'es.upv.paella.backwardButtonPlugin': button('left', 2, {time: SKIP}),
            'es.upv.paella.forwardButtonPlugin': button('left', 3, {time: SKIP}),
            // Phones have keys for the volume, and the time stands below the picture. Their room goes to full screen.
            'es.upv.paella.volumeButtonPlugin': button('left', 4, {enabled: !small}),
            'es.upv.paella.currentTimeLabel': button('left', 5, {enabled: !small}),
            'es.upv.paella.prevSlideNavigatorButton': button('right', 1, {content: ['presentation']}),
            'es.upv.paella.nextSlideNavigatorButton': button('right', 2, {content: ['presentation']}),
            'es.upv.paella.playbackRateButton': button('right', 3, {rates: [0.75, 1, 1.25, 1.5, 1.75, 2], showIcon: false}),
            'es.upv.paella.layoutSelector': button('right', 4),
            'es.upv.paella.captionsSelectorPlugin': button('right', 5),
            'es.upv.paella.qualitySelector': button('right', 6, {showIcon: true}),
            'es.upv.paella.fullscreenButton': button('right', 7),
        },
    };
};

export default class Player {
    /**
     * Player in an element of the page.
     *
     * @param {HTMLElement} element Empty element
     * @param {object} data Data of the video
     */
    constructor(element, data) {
        this.element = element;
        this.data = data;
        this.paella = null;
        this.audio = null;
        this.time = 0;
        this.playing = false;
        this.started = false;
        this.listeners = {};
        this.queue = Promise.resolve();
    }

    /**
     * Adds a listener.
     *
     * @param {string} name time, play, pause, ended, error or mode
     * @param {Function} handler
     */
    on(name, handler) {
        (this.listeners[name] ??= []).push(handler);
    }

    /**
     * Calls the listeners.
     *
     * @param {string} name
     * @param {*} value
     */
    emit(name, value) {
        (this.listeners[name] || []).forEach((handler) => handler(value));
    }

    /**
     * Notes the state and tells it.
     *
     * @param {boolean} playing
     */
    setPlaying(playing) {
        if (this.playing !== playing) {
            this.playing = playing;
            this.emit(playing ? 'play' : 'pause', this.time);
        }
    }

    /**
     * Notes the position and tells it.
     *
     * @param {number} time
     */
    setTime(time) {
        const before = this.time;
        this.time = time;
        this.emit('time', {time, before});
    }

    /**
     * Completes the control bar for screen readers: the lists have roles that hide their entries, and the slider has no name.
     */
    async describeControls() {
        const label = await getString('player_position', 'mod_opencastvideo');
        this.element.querySelectorAll('nav[role], nav ul[role]').forEach((list) => list.removeAttribute('role'));
        this.element.querySelectorAll('input[type="range"]').forEach((slider) => {
            if (!slider.hasAttribute('aria-label')) {
                slider.setAttribute('aria-label', label);
            }
        });
    }

    /**
     * Moves the focus to the first button of the control bar.
     */
    focus() {
        this.element.querySelector('button[tabindex="0"]')?.focus();
    }

    /**
     * Loads the player at the first use.
     *
     * @returns {Promise}
     */
    async load() {
        if (this.paella) {
            return;
        }
        const {Paella, Events, plugins} = await loadBundle();
        const config = buildConfig(this.data.manifest, this.element.clientWidth < 480);
        const paella = new Paella(this.element, {
            loadConfig: async() => config,
            getVideoId: async() => this.data.id,
            getManifestUrl: async() => '',
            getManifestFileUrl: async() => '',
            loadVideoManifest: async() => JSON.parse(JSON.stringify(this.data.manifest)),
            // The player knows "de", but not "de-ch".
            getLanguageFunction: () => (document.documentElement.lang || 'en').split('-')[0],
            plugins,
        });
        this.paella = paella;
        paella.addCustomPluginIcon('es.upv.paella.backwardButtonPlugin', 'backwardIcon', skipIcon(true));
        paella.addCustomPluginIcon('es.upv.paella.forwardButtonPlugin', 'forwardIcon', skipIcon(false));
        try {
            await paella.loadManifest();
            // The English texts of the player have the Spanish word here. They are loaded with the manifest.
            paella.addDictionary('en', {Pause: 'Pause'});
            await paella.loadPlayer();
            await this.describeControls();
        } catch (error) {
            this.paella = null;
            this.element.replaceChildren();
            throw error;
        }
        paella.bindEvent(Events.PLAY, () => this.setPlaying(true));
        paella.bindEvent(Events.PAUSE, () => this.setPlaying(false));
        paella.bindEvent(Events.TIMEUPDATE, (event) => this.audio || this.setTime(event.currentTime));
        paella.bindEvent(Events.SEEK, (event) => this.audio || this.setTime(event.newTime));
        paella.bindEvent(Events.ENDED, () => {
            this.setPlaying(false);
            this.emit('ended');
        });
        // An address that has ended, or a lost connection. The event does not bubble, so it is caught on its way down.
        this.element.addEventListener('error', (event) => {
            if (event.target.matches?.('video, audio, source')) {
                this.emit('error');
            }
        }, true);
    }

    /**
     * Plays, from a position if one is given.
     *
     * @param {number|null} time
     * @returns {Promise}
     */
    play(time = null) {
        // One after the other, because two clicks in a row must not load the player twice.
        this.queue = this.queue.catch(() => null).then(async() => {
            this.started = true;
            if (!this.data.hasvideo && !this.audio) {
                await this.openAudio();
            }
            if (this.audio) {
                if (time !== null) {
                    this.audio.currentTime = time;
                }
                return this.audio.play();
            }
            await this.load();
            if (time !== null) {
                await this.paella.videoContainer.setCurrentTime(time);
            }
            return this.paella.play();
        });
        return this.queue;
    }

    /**
     * Stops for a moment.
     *
     * @returns {Promise}
     */
    async pause() {
        if (this.audio) {
            this.audio.pause();
        } else if (this.paella) {
            await this.paella.pause();
        }
    }

    /**
     * Goes to a position without a change of the state.
     *
     * @param {number} time
     * @returns {Promise}
     */
    async seek(time) {
        if (this.audio) {
            this.audio.currentTime = time;
        } else if (this.paella) {
            await this.paella.videoContainer.setCurrentTime(time);
        }
        this.setTime(time);
    }

    /**
     * Creates the audio element.
     */
    async openAudio() {
        if (!this.data.audio) {
            throw new Error('There is no sound');
        }
        const audio = document.createElement('audio');
        audio.controls = true;
        audio.preload = 'auto';
        audio.src = this.data.audio.url;
        audio.addEventListener('play', () => this.setPlaying(true));
        audio.addEventListener('pause', () => this.setPlaying(false));
        audio.addEventListener('timeupdate', () => this.setTime(audio.currentTime));
        audio.addEventListener('seeking', () => this.setTime(audio.currentTime));
        audio.addEventListener('ended', () => this.emit('ended'));
        audio.addEventListener('error', () => this.emit('error'));
        this.audio = audio;
        if ('mediaSession' in navigator) {
            // Title and buttons on the lock screen of a phone.
            navigator.mediaSession.metadata = new window.MediaMetadata({
                title: this.data.title,
                artwork: [{src: new URL(this.data.manifest.metadata.preview, window.location.href).href}],
            });
            navigator.mediaSession.setActionHandler('seekbackward', () => this.seek(Math.max(0, this.time - 10)));
            navigator.mediaSession.setActionHandler('seekforward', () => this.seek(this.time + 10));
        }
        this.emit('mode', audio);
    }

    /**
     * Changes between video and sound only, at the same position.
     *
     * @param {boolean} on
     * @returns {Promise}
     */
    async listen(on) {
        const {time, playing} = this;
        if (on === Boolean(this.audio)) {
            return;
        }
        if (on) {
            if (this.paella) {
                await this.paella.pause();
            }
            await this.openAudio();
            this.audio.currentTime = time;
        } else {
            this.audio.pause();
            this.audio.removeAttribute('src');
            this.audio = null;
            this.emit('mode', null);
            await this.load();
            await this.paella.videoContainer.setCurrentTime(time);
        }
        if (playing) {
            await this.play();
        }
    }

    /**
     * Loads everything again with new addresses, at the same position.
     *
     * @param {object} data
     * @returns {Promise}
     */
    async renew(data) {
        const {time, audio} = this;
        this.data = data;
        if (audio) {
            audio.src = data.audio.url;
        } else if (this.paella) {
            const old = this.paella;
            this.paella = null;
            await old.unload().catch(() => null);
            this.element.replaceChildren();
        }
        this.playing = false;
        await this.play(time);
    }
}
