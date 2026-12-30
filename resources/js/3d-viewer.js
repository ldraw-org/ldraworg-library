import { LDrawViewer, parseColors, payloadSource } from 'ldraw-viewer';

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
const START = { view: 'normal', shuffle: 0, studLogos: false, origin: false, texmapFallback: false, mainColor: null };

// What the buttons show. They read and change it as $store.viewer3d
let store = null;

const applyView = () => {
    const { view, shuffle, studLogos, origin, texmapFallback, mainColor } = store;
    // refine: false draws the photo view once, instead of improving it step by step while nothing moves
    return viewer?.update({ ...VIEWS[view], refine: false, shuffle, studLogos, origin, texmapFallback, mainColor });
};

// The colours of LDConfig.ldr for the main colour picker. 24 is only for edge lines
const MAIN_COLOR = 16;
const EDGE_COLOR = 24;
// The one from the !PREVIEW line comes first, then 16
const colorList = (ldconfig, startColor) => [...parseColors(ldconfig).values()]
    .filter(({ code }) => code !== EDGE_COLOR)
    .map(({ code, name, value, alpha, group }) => ({
        code,
        name: code === MAIN_COLOR ? 'Main colour' : name.replaceAll('_', ' '),
        group: code === MAIN_COLOR ? '' : group,
        preview: code === startColor && code !== MAIN_COLOR,
        css: `rgb(${value >> 16} ${(value >> 8) & 255} ${value & 255} / ${alpha / 255})`,
    }))
    .sort((a, b) => b.preview - a.preview);

document.addEventListener('alpine:init', () => {
    Alpine.store('viewer3d', {
        ...START,
        hasTexture: false,
        startColor: MAIN_COLOR, // What the !PREVIEW line of the part says
        colors: [],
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
        reset() {
            Object.assign(this, START);
            viewer?.update({ lightAngle: 0 }); // The light dial of the viewer changes it, not the buttons
            applyView();
        },
        get color() {
            const code = this.mainColor ?? this.startColor;
            return this.colors.find((color) => color.code === code);
        },
        pickColor(code) {
            this.mainColor = code;
            applyView();
        },
        say(message, type = 'info') {
            this.message = message;
            this.messageType = type;
        },
    });
    store = Alpine.store('viewer3d');

    Alpine.data('viewer3dColorPicker', () => ({
        open: false,
        search: '',
        stepped: false, // With the arrow keys, since the search changed
        // The button itself only shows the colour and its code
        get label() {
            const { code, name } = store.color ?? { code: MAIN_COLOR };
            return `Main colour: ${code === MAIN_COLOR ? code : `${code} ${name}`}`;
        },
        get groups() {
            const words = this.search.toLowerCase().split(/\s+/).filter(Boolean);
            const groups = new Map([['', []]]); // At the top, without a heading
            for (const color of store.colors) {
                const text = `${color.name} ${color.group}`.toLowerCase();
                if (words.every((word) => /^\d+$/.test(word) ? String(color.code).startsWith(word) : text.includes(word))) {
                    const exact = words.includes(String(color.code)); // 37 comes before 370
                    const title = color.preview || exact ? '' : color.group;
                    const others = groups.get(title) ?? [];
                    groups.set(title, exact ? [color, ...others] : [...others, color]);
                }
            }
            return [...groups].map(([title, colors]) => ({ title, colors })).filter(({ colors }) => colors.length > 0);
        },
        toggled(isOpen) {
            this.open = isOpen;
            if (!isOpen) {
                this.search = '';
                this.stepped = false;
                return;
            }
            // Under the button, inside the window
            const { button, list, search } = this.$refs;
            const { left, bottom } = button.getBoundingClientRect();
            list.style.left = `${Math.max(8, Math.min(left, window.innerWidth - list.offsetWidth - 8))}px`;
            list.style.top = `${bottom + 4}px`;
            list.style.maxHeight = `${Math.min(440, window.innerHeight - bottom - 12)}px`;
            this.$nextTick(() => list.querySelector('[aria-current]')?.scrollIntoView({ block: 'center' })); // The colours are not in the list yet
            search.focus();
        },
        // The arrow keys: the next or previous colour that the list shows, or would show
        step(by) {
            const colors = this.groups.flatMap((group) => group.colors);
            const now = colors.findIndex(({ code }) => code === store.color?.code);
            const next = now < 0 ? colors.at(by > 0 ? 0 : -1) : colors[now + by];
            if (next) {
                store.pickColor(next.code);
                this.stepped = true;
                this.$nextTick(() => this.$refs.list.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' }));
            }
        },
        // The first colour found, or the one the arrow keys went to
        enter() {
            if (this.search.trim() && !this.stepped) {
                this.pick(this.groups[0]?.colors[0]);
            } else {
                this.$refs.list.hidePopover();
            }
        },
        pick(color) {
            if (color) {
                store.pickColor(color.code);
                this.$refs.list.hidePopover();
            }
        },
    }));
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
    Object.assign(store, START, { hasTexture: false, startColor: MAIN_COLOR, colors: [] });
    store.say('Loading…');

    try {
        const parts = model.modelType === 'user' ? model.parts : await fetchParts(model);
        const source = await payloadSource(parts, model.mainModelName, resolveFile);
        if (token !== request) {
            return;
        }
        const current = viewer = new LDrawViewer(document.getElementById('3d-viewer-canvas'), { view: { viewCube: true, lightDial: true } });
        store.hasTexture = Object.keys(parts).some((name) => name.toLowerCase().endsWith('.png'));
        await applyView(); // The buttons work while the model loads
        await current.load(source);
        if (token !== request) {
            return;
        }
        store.startColor = current.mainColor;
        store.colors = colorList(source.ldconfig, current.mainColor);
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
