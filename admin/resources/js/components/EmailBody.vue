<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { sanitizeEmailDocument } from '@/lib/sanitizeEmail';

const props = defineProps({ html: { type: String, default: '' } });

// A message is shown in its own document, so the app's CSS (Tailwind preflight, theme,
// font) does not change it and its own CSS (<style>, media queries) does not change the app.
// Scripts cannot run: the sandbox has no allow-scripts and the CSP below allows none.
const CSP = "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'; font-src data: https:";

const BASE_CSS = `
html { background: #fff; }
body { margin: 0; color: #171717; font: 14px/1.5 Arial, Helvetica, sans-serif; overflow-y: hidden; }
#w { box-sizing: border-box; padding: 16px; transform-origin: 0 0; overflow-wrap: break-word; }
img { max-width: 100%; height: auto; }
a { color: #1a56db; }
blockquote { margin: 8px 0 8px 4px; padding-left: 12px; border-left: 3px solid #d4d4d4; color: #525252; }
pre { white-space: pre-wrap; }
@media (max-width: 480px) { #w { padding: 8px; } }
`;

const srcdoc = computed(
    () => `<!doctype html><html><head><meta charset="utf-8">`
        + `<meta http-equiv="Content-Security-Policy" content="${CSP}">`
        + `<meta name="viewport" content="width=device-width, initial-scale=1">`
        + `<base target="_blank"><style>${BASE_CSS}</style></head>`
        + `<body><div id="w">${sanitizeEmailDocument(props.html)}</div></body></html>`,
);

const frame = ref(null);
const height = ref(160);
const MIN_SCALE = 0.35;

// A fixed-width layout (a 600px newsletter on a 375px phone) is scaled down to fit instead of
// scrolling sideways. Messages with their own media queries already fit and are not scaled.
function fit() {
    const el = frame.value;
    const doc = el?.contentDocument;
    const w = doc?.getElementById('w');
    const available = el?.clientWidth;
    if (! w || ! available) return;

    w.style.transform = '';
    w.style.width = '';
    const needed = Math.max(w.scrollWidth, available);
    const scale = Math.max(available / needed, MIN_SCALE);
    if (scale < 1) {
        w.style.width = `${available / scale}px`;
        w.style.transform = `scale(${scale})`;
    }
    doc.body.style.overflowX = needed * scale > available + 1 ? 'auto' : 'hidden';
    height.value = Math.ceil(w.offsetHeight * scale) + 1;
}

let resizeObserver = null;

function onLoad() {
    const doc = frame.value?.contentDocument;
    if (! doc) return;
    fit();
    // Images and fonts that arrive later change the size.
    doc.addEventListener('load', fit, true);
    doc.fonts?.ready.then(fit);
    resizeObserver?.disconnect();
    resizeObserver = new ResizeObserver(fit);
    resizeObserver.observe(frame.value);
}

onBeforeUnmount(() => resizeObserver?.disconnect());
</script>

<template>
    <iframe
        ref="frame"
        :srcdoc="srcdoc"
        sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
        referrerpolicy="no-referrer"
        title="Message"
        class="block w-full border-0 bg-white"
        :style="{ height: `${height}px` }"
        @load="onLoad"
    />
</template>
