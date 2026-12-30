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

    try {
        const parts = model.modelType === 'user' ? model.parts : await fetchParts(model);
        const source = await payloadSource(parts, model.mainModelName, resolveFile);
        if (token !== request) {
            return;
        }
        const current = viewer = new LDrawViewer(document.getElementById('3d-viewer-canvas'));
        await current.load(source);
        if (token === request && current.missing.length > 0) {
            console.warn('3D viewer: missing files', current.missing);
        }
    } catch (error) {
        console.error('3D viewer: could not load the model', error);
        if (token === request) {
            shownKey = null; // Allow a retry
        }
    }
};

const toggle = (option) => viewer?.update({ [option]: !viewer.state[option] });

document.addEventListener('livewire:init', () => {
    Livewire.on('3d-viewer-render-model', renderModel);
    Livewire.on('3d-viewer-default-mode', () => viewer?.reset());
    // Another number gives other colours
    Livewire.on('3d-viewer-harlequin-mode', () => viewer?.update({ mode: 'harlequin', shuffle: Math.floor(Math.random() * 1e6) }));
    Livewire.on('3d-viewer-bfc-mode', () => viewer?.update({ mode: 'bfc' }));
    Livewire.on('3d-viewer-physical-mode', () => toggle('photo'));
    Livewire.on('3d-viewer-stud-logos', () => toggle('studLogos'));
    Livewire.on('3d-viewer-show-origin', () => toggle('origin'));
    Livewire.on('3d-viewer-texmap-fallback', () => toggle('texmapFallback'));
});
