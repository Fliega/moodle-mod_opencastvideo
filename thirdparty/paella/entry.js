// Entry file of the Paella bundle. See readme_moodle.txt for the build command.
import '@asicupv/paella-core/paella-core.css';
import '@asicupv/paella-basic-plugins/paella-basic-plugins.css';
import '@asicupv/paella-slide-plugins/paella-slide-plugins.css';
import {Paella, Events, plugins as corePlugins} from '@asicupv/paella-core';
import {basicPlugins} from '@asicupv/paella-basic-plugins';
import {slidePlugins} from '@asicupv/paella-slide-plugins';
import {videoPlugins} from '@asicupv/paella-video-plugins';

const plugins = [...corePlugins, ...basicPlugins, ...slidePlugins, ...videoPlugins];
export {Paella, Events, plugins};
