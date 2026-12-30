# LDraw.org Library Manager

[LDraw.org Library](https://library.ldraw.org)

This is the main repository for the LDraw.org Library

All sources (unless otherwise noted by a local LICENSE file) are
copyright © Orion Pobursky and other contributors
and released under the MIT License. See LICENSE for more details.

## 3D viewer: ldraw-webgl-viewer
Source: https://github.com/ldraw-org/ldraw-webgl-viewer
Used by `resources/js/3d-viewer.js` through the npm package `ldraw-viewer`, which npm installs from the git repo at the commit given in `package.json` and builds on install. This needs `git` and access to GitHub. `.npmrc` allows it, as npm 12 refuses git dependencies by default.
To update: run `npm install github:ldraw-org/ldraw-webgl-viewer#<commit>` with the full commit hash, then `npm run build`.
