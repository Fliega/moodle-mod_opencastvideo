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
 * Sends recordings to Moodle in pieces, and shows what Opencast makes of them.
 *
 * @module     mod_opencastvideo/uploader
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {alert as showAlert, saveCancelPromise} from 'core/notification';
import {call, LOGGEDOUT} from 'mod_opencastvideo/repository';
import {explain, isLoggedOut} from 'mod_opencastvideo/fault';
import {clock, fill, icon, make, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'clip_up', 'clip_down', 'clip_remove', 'clip_kind', 'clip_camera', 'clip_slides', 'clip_title',
    'upload_joined', 'upload_nojoin',
    'upload_toolarge', 'upload_filetype', 'upload_sending', 'upload_waiting', 'upload_checking',
    'upload_leave', 'upload_leavetext', 'upload_stop', 'upload_remaining', 'upload_status_receiving', 'upload_status_queued',
    'upload_status_processing', 'upload_status_done', 'upload_status_failed', 'upload_remove', 'upload_watch',
    'upload_ended', 'upload_loggedout',
];
/**
 * Size of a file for people.
 *
 * @param {number} bytes
 * @returns {string}
 */
const amount = (bytes) => bytes < 1048576 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`;

/** Waiting times after a failed piece, in milliseconds. */
const DELAYS = [1000, 3000, 8000, 15000, 30000];
/** Milliseconds one piece may take. */
const LIMIT = 300000;

/**
 * Waits, but not longer than until somebody stops the upload.
 *
 * @param {number} time
 * @param {AbortSignal} signal
 * @returns {Promise}
 */
const sleep = (time, signal) => new Promise((resolve) => {
    const timer = window.setTimeout(resolve, time);
    signal.addEventListener('abort', () => {
        window.clearTimeout(timer);
        resolve();
    }, {once: true});
});

/**
 * Length of a video or a sound file.
 *
 * @param {File} file
 * @returns {Promise<number>} Seconds, 0 if the browser cannot read it
 */
const readDuration = (file) => new Promise((resolve) => {
    const video = document.createElement('video');
    const url = URL.createObjectURL(file);
    const done = (value) => {
        URL.revokeObjectURL(url);
        resolve(Number.isFinite(value) ? Math.round(value) : 0);
    };
    video.preload = 'metadata';
    video.onloadedmetadata = () => done(video.duration);
    video.onerror = () => done(0);
    window.setTimeout(() => done(0), 10000);
    video.src = url;
});

export default class Uploader {
    /**
     * @param {HTMLElement} root
     * @param {object} config
     * @param {Function} isBusy Whether somebody is writing something on the page
     */
    constructor(root, config, isBusy = () => false) {
        this.root = root;
        this.config = config;
        this.isBusy = isBusy;
        this.clips = [];
        this.stopped = null;
    }

    /**
     * Part of the page.
     *
     * @param {string} name
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Starts the upload form.
     */
    async start() {
        this.strings = await texts(KEYS);
        const drop = this.region('drop');
        const files = this.region('files');
        files.addEventListener('change', () => {
            this.add([...files.files]);
            files.value = '';
        });
        ['dragenter', 'dragover'].forEach((name) => drop.addEventListener(name, (event) => {
            event.preventDefault();
            drop.classList.add('ocv-over');
        }));
        ['dragleave', 'drop'].forEach((name) => drop.addEventListener(name, (event) => {
            event.preventDefault();
            drop.classList.remove('ocv-over');
        }));
        drop.addEventListener('drop', (event) => this.add([...event.dataTransfer.files]));
        this.root.querySelector('[data-action="clear"]').addEventListener('click', () => {
            this.clips = [];
            this.show();
        });
        this.root.querySelector('[data-action="stop"]').addEventListener('click', () => this.stop());
        this.region('uploadform').addEventListener('submit', (event) => {
            event.preventDefault();
            this.send();
        });
        window.addEventListener('beforeunload', (event) => {
            if (this.stopped) {
                event.preventDefault();
            }
        });
        this.watch();
    }

    /**
     * Adds files to the list.
     *
     * @param {File[]} files
     */
    async add(files) {
        const {extensions, maxclips} = this.config;
        const good = files.filter((file) => extensions.includes(file.name.split('.').pop().toLowerCase()));
        this.problem = good.length < files.length ? fill(this.strings.upload_filetype, extensions.join(', ')) : '';
        const title = this.region('uploadform').elements.title;
        const start = this.clips.length;
        // Recorders number their files, so the order of the names is the best start.
        good.sort((a, b) => a.name.localeCompare(b.name, undefined, {numeric: true}));
        this.clips.push(...good.slice(0, maxclips - start).map((file) => ({
            file,
            kind: /slide|screen|present(ation|erview)|vga|hdmi/i.test(file.name) ? 'presentation' : 'presenter',
            title: file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim(),
            duration: 0,
        })));
        if (!title.value && this.clips.length) {
            title.value = this.clips[0].title;
        }
        if (this.clips.length === 2 && this.clips.every((clip) => clip.kind === 'presenter') && !this.config.joins) {
            // Two files are most often the camera and the slides of one lecture.
            this.clips[1].kind = 'presentation';
        }
        this.show();
        await Promise.all(this.clips.filter((clip) => !clip.duration).map(async(clip) => {
            clip.duration = await readDuration(clip.file);
        }));
        this.show();
    }

    /**
     * Shows the chosen files.
     */
    show() {
        const {strings, clips} = this;
        this.region('uploaddetails').hidden = !clips.length;
        this.region('drop').classList.toggle('ocv-compact', clips.length > 0);
        this.region('clips').replaceChildren(...clips.map((clip, i) => {
            const kind = make('select', {
                'class': 'form-control form-select',
                'aria-label': `${strings.clip_kind}: ${clip.file.name}`,
            }, [
                make('option', {value: 'presenter', text: strings.clip_camera, selected: clip.kind === 'presenter'}),
                make('option', {value: 'presentation', text: strings.clip_slides, selected: clip.kind === 'presentation'}),
            ]);
            kind.addEventListener('change', () => {
                clip.kind = kind.value;
                this.show();
            });
            const title = make('input', {
                type: 'text', 'class': 'form-control', value: clip.title, maxlength: 255,
                'aria-label': `${strings.clip_title}: ${clip.file.name}`,
            });
            title.addEventListener('input', () => {
                clip.title = title.value;
            });
            const button = (label, sign, disabled, action) => {
                const element = make('button', {
                    type: 'button', 'class': 'ocv-small', 'aria-label': `${label}: ${clip.file.name}`, title: label, disabled,
                }, [icon(sign)]);
                element.addEventListener('click', () => {
                    action();
                    this.show();
                });
                return element;
            };
            const move = (step) => () => {
                clips.splice(i, 1);
                clips.splice(i + step, 0, clip);
            };
            return make('li', {}, [
                make('span', {'class': 'ocv-clipname'}, [
                    make('span', {text: clip.file.name}),
                    make(
                        'small',
                        {text: `${amount(clip.file.size)}${clip.duration ? ` · ${clock(clip.duration)}` : ''}`}
                    ),
                ]),
                kind,
                this.isJoined() && clip.kind === 'presenter' ? title : null,
                make('span', {'class': 'ocv-itemtools'}, [
                    clips.length > 1 ? button(strings.clip_up, 'arrow-up', i === 0, move(-1)) : null,
                    clips.length > 1 ? button(strings.clip_down, 'arrow-down', i === clips.length - 1, move(1)) : null,
                    button(strings.clip_remove, 'xmark', false, () => clips.splice(i, 1)),
                ]),
            ]);
        }));
        const fault = this.fault();
        const info = this.region('clipinfo');
        info.textContent = fault || this.problem || (this.isJoined() ? strings.upload_joined : '');
        info.classList.toggle('ocv-fault', Boolean(fault));
        this.root.querySelector('[data-region="uploaddetails"] [type="submit"]').disabled = Boolean(fault);
    }

    /**
     * Whether clips are joined to one video.
     *
     * @returns {boolean}
     */
    isJoined() {
        return ['presenter', 'presentation'].some((kind) => this.clips.filter((clip) => clip.kind === kind).length > 1);
    }

    /**
     * Reason why the files cannot be sent.
     *
     * @returns {string}
     */
    fault() {
        if (this.clips.reduce((sum, clip) => sum + clip.file.size, 0) > this.config.maxsize) {
            return fill(this.strings.upload_toolarge, `${Math.round(this.config.maxsize / 1073741824)} GB`);
        }
        return this.isJoined() && !this.config.joins ? this.strings.upload_nojoin : '';
    }

    /**
     * Shows how far the upload is.
     *
     * @param {number} percent
     * @param {string} text
     */
    state(percent, text) {
        const bar = this.region('uploading').querySelector('.ocv-bar');
        bar.setAttribute('aria-valuenow', Math.round(percent));
        bar.firstElementChild.style.width = `${percent}%`;
        this.region('uploadstate').textContent = text;
    }

    /**
     * Sends all files.
     */
    async send() {
        if (this.stopped) {
            return;
        }
        const {strings, config, clips} = this;
        const {title, presenter, series, workflow} = this.region('uploadform').elements;
        const stop = new AbortController();
        const all = clips.reduce((sum, clip) => sum + clip.file.size, 0);
        this.region('uploaddetails').hidden = true;
        this.region('drop').hidden = true;
        this.region('uploading').hidden = false;
        this.region('uploadname').textContent = title.value;
        this.stopped = stop;
        this.state(0, fill(strings.upload_sending, 0));
        let id = 0;
        let loggedout = false;
        let reason = '';
        try {
            const upload = await call('start_upload', {
                cmid: config.cmid,
                title: title.value,
                presenter: presenter.value,
                seriesid: series?.value || '',
                workflow: workflow?.value || '',
                clips: clips.map((clip) => ({
                    name: clip.file.name, size: clip.file.size, kind: clip.kind, title: clip.title, duration: clip.duration,
                })),
            });
            id = upload.id;
            const started = Date.now();
            let before = 0;
            for (let i = 0; i < clips.length; i++) {
                const {file} = clips[i];
                let offset = 0;
                while (offset < file.size) {
                    // One piece after the other, because the server adds them to the end of a file.
                    offset = await this.piece(id, i, offset, file.slice(offset, offset + upload.chunk), stop.signal);
                    const sent = before + offset;
                    const left = (Date.now() - started) / sent * (all - sent) / 1000;
                    const percent = 100 * sent / all;
                    this.state(percent, `${fill(strings.upload_sending, Math.floor(percent))} ${
                        left > 5 ? fill(strings.upload_remaining, clock(left)) : ''}`);
                }
                before += file.size;
            }
            this.state(100, strings.upload_checking);
            await this.finish(id, stop.signal);
            this.clips = [];
            title.value = '';
        } catch (error) {
            loggedout = isLoggedOut(error);
            if (loggedout) {
                // Nothing can be deleted without a login. The parts are deleted by the cleaning.
                reason = strings.upload_loggedout;
            } else if (!stop.signal.aborted) {
                reason = await explain(error) || error.message;
            }
            if (id && !loggedout) {
                await call('delete_upload', {cmid: config.cmid, id}).catch(() => null);
            }
        } finally {
            this.stopped = null;
            this.region('uploading').hidden = true;
            this.region('drop').hidden = false;
            this.show();
            if (reason) {
                showAlert(strings.upload_ended, reason);
            }
            if (!loggedout) {
                this.watch();
            }
        }
    }

    /**
     * Hands the files over. The server knows an upload that was handed over already, so a lost answer can be asked for again.
     *
     * @param {number} id
     * @param {AbortSignal} signal
     */
    async finish(id, signal) {
        for (let attempt = 0; ; attempt++) {
            try {
                await call('finish_upload', {id});
                return;
            } catch (error) {
                if (error.errorcode || signal.aborted || attempt >= DELAYS.length) {
                    throw error;
                }
                this.region('uploadstate').textContent = this.strings.upload_waiting;
                await sleep(DELAYS[attempt], signal);
            }
        }
    }

    /**
     * Sends one piece, again and again if the connection is lost.
     *
     * @param {number} id
     * @param {number} clip
     * @param {number} offset
     * @param {Blob} body
     * @param {AbortSignal} signal
     * @returns {Promise<number>} Bytes the server has
     */
    async piece(id, clip, offset, body, signal) {
        for (let attempt = 0; ; attempt++) {
            if (signal.aborted) {
                throw new DOMException('', 'AbortError');
            }
            const query = new URLSearchParams({id, clip, offset, sesskey: Config.sesskey});
            const limit = new AbortController();
            const timer = window.setTimeout(() => limit.abort(), LIMIT);
            const abort = () => limit.abort();
            signal.addEventListener('abort', abort);
            try {
                const answer = await fetch(`${Config.wwwroot}/mod/opencastvideo/upload.php?${query}`, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/octet-stream'},
                    body,
                    signal: limit.signal,
                });
                const data = await answer.json();
                if (typeof data.size === 'number' && data.size !== offset) {
                    return data.size;
                }
                if ([...LOGGEDOUT, 'nopermissions', 'error_storage'].includes(data.errorcode)) {
                    // Trying again does not help.
                    throw Object.assign(new Error(data.error), {refused: true, errorcode: data.errorcode});
                }
                // An answer without a byte more than before is a failure too.
                throw Object.assign(new Error(data.error || 'failed'), {errorcode: data.errorcode});
            } catch (error) {
                if (signal.aborted) {
                    throw new DOMException('', 'AbortError');
                }
                if (error.refused || attempt >= DELAYS.length) {
                    throw error;
                }
                this.region('uploadstate').textContent = this.strings.upload_waiting;
                await sleep(DELAYS[attempt], signal);
            } finally {
                window.clearTimeout(timer);
                signal.removeEventListener('abort', abort);
            }
        }
    }

    /**
     * Stops the upload if the person really wants that.
     */
    async stop() {
        try {
            await saveCancelPromise(this.strings.upload_leave, this.strings.upload_leavetext, this.strings.upload_stop);
            this.stopped?.abort();
        } catch (error) {
            // The upload goes on.
        }
    }

    /**
     * Shows the uploads of the activity, and looks again while Opencast is working.
     */
    async watch() {
        window.clearTimeout(this.timer);
        let uploads = [];
        try {
            uploads = await call('get_uploads', {cmid: this.config.cmid});
        } catch (error) {
            window.console.warn(error);
            if (!isLoggedOut(error)) {
                // What was shown stays, and the next try comes later.
                this.again();
            }
            return;
        }
        const {strings, config} = this;
        const list = this.region('uploads');
        const signs = {
            receiving: 'cloud-arrow-up',
            queued: 'clock',
            processing: 'gears',
            done: 'circle-check',
            failed: 'circle-xmark',
        };
        if (this.before?.some((one) => one.status !== 'done' && uploads.some((now) => now.id === one.id && now.status === 'done'))
                && !this.stopped && !this.clips.length && !this.isBusy()) {
            // The new video can be prepared now.
            window.location.reload();
            return;
        }
        this.before = uploads;
        list.hidden = !uploads.length;
        list.replaceChildren(...uploads.map((upload) => {
            const remove = make('button', {
                type: 'button', 'class': 'ocv-small', 'aria-label': strings.upload_remove, title: strings.upload_remove,
            }, [icon('xmark')]);
            remove.addEventListener('click', async() => {
                remove.disabled = true;
                try {
                    await call('delete_upload', {cmid: config.cmid, id: upload.id});
                } catch (error) {
                    showAlert(strings.upload_remove, await explain(error) || error.message);
                }
                remove.disabled = false;
                this.watch();
            });
            const removable = upload.own && !this.stopped && ['receiving', 'failed', 'done'].includes(upload.status);
            return make('li', {'class': `ocv-upload-${upload.status}`}, [
                icon(signs[upload.status]),
                make('span', {}, [
                    make('strong', {text: upload.title}),
                    make('small', {text: `${strings[`upload_status_${upload.status}`]} · ${upload.time}`}),
                    upload.error ? make('small', {text: upload.error}) : null,
                ]),
                upload.status === 'done' ? make(
                    'a',
                    {'class': 'btn btn-link btn-sm', href: config.viewurl, text: strings.upload_watch}
                ) : null,
                removable ? remove : null,
            ]);
        }));
        if (uploads.some((upload) => ['queued', 'processing'].includes(upload.status))) {
            this.again();
        }
    }

    /**
     * Looks again in a while.
     */
    again() {
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => (document.hidden ? this.later() : this.watch()), 15000);
    }

    /**
     * Waits until the page is seen again.
     */
    later() {
        document.addEventListener('visibilitychange', () => this.watch(), {once: true});
    }
}
