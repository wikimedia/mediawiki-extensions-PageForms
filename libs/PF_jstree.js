/**
 * jsTree installs itself on jQuery only when its CommonJS branch is skipped.
 * ResourceLoader always passes `module`, so the upstream file would call
 * require('jquery') instead of factory(jQuery). Hide that binding so the
 * unmodified jstree.js still attaches $.jstree.
 */
// `module` here is ResourceLoader's parameter, not a Node global.
// eslint-disable-next-line no-global-assign, no-implicit-globals
module = undefined;
