import { LDrawViewer, payloadSource } from 'ldraw-viewer';

// What the 3d-viewer Blade component was rendered with. A 3d-viewer-render-model event can override
// any of these, which is how a modal shows a different model each time it opens.
const defaults = JSON.parse(document.getElementById('3d-viewer-defaults').textContent);

// Where to look for files the payload lacks, most likely folder first: requests to the library are rate limited
const resolveFile = (name) => {
    let folders = ['parts', 'p'];
    if (name.startsWith('s/')) {
        folders = ['parts'];
    } else if (/^(48|8)\//.test(name)) {
        folders = ['p'];
    } else if (/[a-z]{2}.*\.dat$/.test(name)) {
        folders = ['p', 'parts']; // Primitives have words in their names
    }
    return ['/library/official', '/library/unofficial'].flatMap((root) => folders.map((folder) => `${root}/${folder}/${name}`));
};

let viewer = null;
let shownKey = null; // The model currently displayed or loading
let request = 0;     // Bumped on every model change so stale async work can tell it was superseded

// One view at a time: each sets the mode and photo together
const VIEWS = {
    normal: { mode: 'default', photo: false },
    harlequin: { mode: 'harlequin', photo: false },
    bfc: { mode: 'bfc', photo: false },
    photo: { mode: 'default', photo: true },
};
const START = { view: 'normal', shuffle: 0, studLogos: false, origin: false, texmapFallback: false };

// What the buttons show. They read and change it as $store.viewer3d
let store = null;

const applyView = () => {
    const { view, shuffle, studLogos, origin, texmapFallback } = store;
    // refine: false draws the photo view once, instead of improving it step by step while nothing moves
    return viewer?.update({ ...VIEWS[view], refine: false, shuffle, studLogos, origin, texmapFallback });
};

document.addEventListener('alpine:init', () => {
    Alpine.store('viewer3d', {
        ...START,
        hasTexture: false,
        message: '',
        messageType: 'info', // info, warning or error
        show(view) {
            this.view = view;
            if (view === 'harlequin') {
                this.shuffle = Math.floor(Math.random() * 1e6); // Another number gives other colours
            }
            applyView();
        },
        toggle(option) {
            this[option] = !this[option];
            applyView();
        },
        resetDisplay() {
            Object.assign(this, START);
            applyView();
        },
        resetCamera: () => viewer?.fitCamera(),
        say(message, type = 'info') {
            this.message = message;
            this.messageType = type;
        },
    });
    store = Alpine.store('viewer3d');
});

const missingMessage = (files) => {
    const SHOWN = 5;
    const names = files.slice(0, SHOWN).join(', ') + (files.length > SHOWN ? ` and ${files.length - SHOWN} more` : '');
    return `${files.length === 1 ? '1 file is' : `${files.length} files are`} missing: ${names}`;
};

const fetchParts = async ({ modelType, modelId }) => {
    const response = await fetch(`/webgl/${modelType}/${modelId}`);
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    return response.json();
};

// payload (all optional): modelType, modelId, mainModelName, parts, and force to rebuild the same model
const renderModel = async (payload) => {
    const model = { ...defaults, ...payload };
    const key = [model.modelType, model.modelId, model.mainModelName].join(':');
    if (key === shownKey && !model.force) {
        return; // Same model (e.g. the modal was reopened): nothing to do
    }
    shownKey = key;
    const token = ++request;

    // Drop the previous model straight away so it isn't left on screen while the new one loads
    viewer?.dispose();
    viewer = null;
    Object.assign(store, START, { hasTexture: false });
    store.say('Loading…');

    try {
        const parts = model.modelType === 'user' ? model.parts : await fetchParts(model);
        const source = await payloadSource(parts, model.mainModelName, resolveFile);
        if (token !== request) {
            return;
        }
        const current = viewer = new LDrawViewer(document.getElementById('3d-viewer-canvas'));
        store.hasTexture = Object.keys(parts).some((name) => name.toLowerCase().endsWith('.png'));
        await applyView(); // The buttons work while the model loads
        await current.load(source);
        if (token !== request) {
            return;
        }
        if (current.missing.length > 0) {
            console.warn('3D viewer: missing files', current.missing);
            store.say(missingMessage(current.missing), 'warning');
        } else {
            store.say('');
        }
    } catch (error) {
        console.error('3D viewer: could not load the model', error);
        if (token === request) {
            shownKey = null; // Allow a retry
            store.say('The model could not be loaded. Please try again.', 'error');
        }
    }
};

document.addEventListener('livewire:init', () => Livewire.on('3d-viewer-render-model', renderModel));
