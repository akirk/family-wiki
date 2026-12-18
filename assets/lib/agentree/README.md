# Agentree relationship engine

Vendored from https://github.com/pmaiorana/agentree at 01fcfd638d688671e8b2c3c6a8dae5cef15f2a1e (MIT).
`model.js` and `connect.js` are unchanged upstream sources. `agentree.js` wraps
both in a classic script, removing only module imports/exports and exposing the
relationship functions used by Familypedia. Retain LICENSE when updating or distributing.
No upstream viewer, research tools, or npm dependencies are required.

To regenerate: `python3 assets/lib/agentree/build.py`.

The relationship chart geometry in `assets/related-view.js` also adapts
`viewer/connectview.js` from the same commit, under the included MIT license.

`fan.js` adapts `viewer/fan.js` from the same commit, retaining its wedge geometry,
name layout and parent ordering. It uses Familypedia's dates and omits upstream
relationship captions. Traversal stops at cycles, 40 generations, or 10,000 slots.
The interactive tree supplies navigation, zoom, accessible selection and translated
unknown-parent labels.
