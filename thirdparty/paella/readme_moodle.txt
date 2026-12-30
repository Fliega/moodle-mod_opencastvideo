Paella Player 2 for Moodle
==========================

The files paella.js and paella.css hold these packages in one bundle:

  @asicupv/paella-core           2.12.16   ECL-2.0
  @asicupv/paella-basic-plugins  2.6.2     ECL-2.0
  @asicupv/paella-slide-plugins  2.6.2     ECL-2.0
  @asicupv/paella-video-plugins  2.5.3     ECL-2.0
  hls.js                         1.7.5     Apache-2.0
  webvtt-parser                  2.2.0     CC0-1.0
  @ferserc1/input-style-unifier  0.0.2     MIT

Source: https://github.com/polimediaupv

To build a new version:

1. In an empty folder: npm install esbuild @asicupv/paella-core @asicupv/paella-basic-plugins
   @asicupv/paella-slide-plugins @asicupv/paella-video-plugins
2. Copy entry.js of this folder next to package.json.
3. npx esbuild entry.js --bundle --minify --format=iife --global-name=ModOpencastvideoPaella --target=es2020
   --legal-comments=eof --outfile=out/paella.js
4. Copy out/paella.js and out/paella.css here, and change the versions in this file and in thirdpartylibs.xml.

There are no local changes in the code of the packages.
