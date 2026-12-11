// A small fake of the VideoOptimizer API for the end-to-end tests: OpenAPI-shaped, synthetic fixtures (no real
// organization data), a storage stub for presigned PUTs (returns an ETag) and a tiny HLS + MP4 for playback.
//
//   node fake-api/server.mjs            (FAKE_API_PORT http, default 9411: the API for the server-side client;
//                                         FAKE_TLS_PORT https, default 9412: what the browser reaches)
//
// The browser is started with --host-resolver-rules that map the production host names (*.videooptimizer.eu,
// object-storage.scale.sc) to the https port, and ignores the self-signed certificate (certs/), so the extension's
// production URL allowlists see the host names they expect.
//
// Control endpoints (tests only): POST /__fake/reset, POST /__fake/mode {reject, status}, POST /__fake/remove {uuid},
// GET /__fake/calls.
import http from 'node:http';
import https from 'node:https';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const PORT = Number(process.env.FAKE_API_PORT || 9411);
const TLS_PORT = Number(process.env.FAKE_TLS_PORT || 9412);
const CDN = 'https://e2e.cdn.videooptimizer.eu';

export const IDS = {
  library: '11111111-1111-4111-8111-111111111111',
  deliveryLibrary: '22222222-2222-4222-8222-222222222222',
  video: 'aaaaaaaa-0001-4000-8000-000000000001',
  video2: 'aaaaaaaa-0002-4000-8000-000000000002',
  video3: 'aaaaaaaa-0003-4000-8000-000000000003',
  processing: 'aaaaaaaa-0004-4000-8000-000000000004',
  delivery: 'aaaaaaaa-0005-4000-8000-000000000005',
  unknown: 'ffffffff-ffff-4fff-8fff-ffffffffffff',
};

const now = () => new Date().toISOString();
let state;
let calls;
let mode;

function reset() {
  calls = [];
  mode = { reject: false, status: 0 };
  const lib = (id, name, managed, count) => ({
    id, name, description: null, codec: 'h264', resolutions: '360p,720p', encoding_quality: 'performance', video_count: count,
    storage_usage: 1048576, media_managed: managed, created_at: '2026-01-01T10:00:00.000Z', updated_at: '2026-01-01T10:00:00.000Z',
    available_codecs: ['h264'], available_resolutions: ['360p', '480p', '720p', '1080p'],
  });
  const video = (uuid, title, libraryId, extra = {}) => ({
    uuid, title, status: 'ready', ready: true, error: null, duration: 6, resolution: '320x180', views: 3,
    poster: { source: 'thumbnail', custom_status: 'none' }, library_id: libraryId,
    options: { loop: false, muted: false, preload: true, autoplay: false, responsive: true }, metadata: {}, tags: [],
    created_at: '2026-01-02T10:00:00.000Z', ...extra,
  });
  state = {
    libraries: [lib(IDS.library, 'E2E Library', true, 4), lib(IDS.deliveryLibrary, 'E2E Delivery only', false, 1)],
    videos: [
      video(IDS.video, 'E2E Sample one', IDS.library, { tags: ['demo'], metadata: { campaign: 'e2e' } }),
      video(IDS.video2, 'E2E Sample two', IDS.library, { tags: ['demo', 'promo'] }),
      video(IDS.video3, 'E2E Sample three', IDS.library),
      video(IDS.processing, 'E2E Processing', IDS.library, { status: 'processing', ready: false, duration: 0, resolution: '' }),
      video(IDS.delivery, 'E2E Delivery video', IDS.deliveryLibrary),
    ],
    tags: ['demo', 'promo'],
    languages: [{ code: 'de', label: 'Deutsch', video_count: 0 }, { code: 'en', label: 'English', video_count: 0 }],
    subtitles: {},
    uploads: {},
    ready_at: {},
  };
}
reset();

const mediaUrl = (p) => `${CDN}${p}`;
const withUrls = (v) => {
  const processing = v.status === 'processing';
  return {
    ...v,
    poster_url: processing ? null : `https://poster.videooptimizer.eu/media/poster/${v.uuid}.svg`,
    thumbnail_url: processing ? null : mediaUrl(`/media/thumb/${v.uuid}/0.svg`),
    hls_url: `https://api.videooptimizer.eu/api/v1/videos/${v.uuid}/hls/master.m3u8`,
    embed_url: `https://player.videooptimizer.eu/embed-page/${v.uuid}`,
  };
};

function refreshProcessing() {
  for (const v of state.videos) {
    if (v.status === 'processing' && state.ready_at[v.uuid] && Date.now() >= state.ready_at[v.uuid]) {
      Object.assign(v, { status: 'ready', ready: true, duration: 6, resolution: '320x180' });
    }
  }
}

const json = (res, status, body, headers = {}) => {
  res.writeHead(status, { 'Content-Type': 'application/json', ...headers });
  res.end(JSON.stringify(body));
};
const apiError = (res, status, code, message) => json(res, status, { error: { code, message } });
const uuidRe = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

function page(items, url) {
  const limit = Math.max(1, Math.min(100, Number(url.searchParams.get('limit') || 20)));
  const offset = Number(Buffer.from(url.searchParams.get('cursor') || 'MA', 'base64url').toString() || 0) || 0;
  const slice = items.slice(offset, offset + limit);
  const more = offset + limit < items.length;
  return { data: slice, pagination: { next_cursor: more ? Buffer.from(String(offset + limit)).toString('base64url') : null, has_more: more } };
}

function embedFor(v) {
  if (v.status === 'processing') return null;
  const tracks = (state.subtitles[v.uuid] || []).map((t) => ({ kind: t.kind || 'subtitles', label: t.label, srclang: t.language, src: mediaUrl(`/media/subtitle.vtt`), default: !!t.is_default }));
  return {
    theme: { accentColor: '#8347EA', controlBarBg: 'rgba(0,0,0,0.7)', playButtonShape: 'round', playButtonSize: 'medium', controls: true, bigPlayButton: true, fullscreenButton: true, pictureInPicture: true, playbackSpeed: true, qualitySelector: true, volumeControl: true, timeDisplay: true, loopButton: false, autoplay: false, mutedStart: false, interactive: true, preload: 'auto' },
    sources: [
      { src: mediaUrl('/media/hls/index.m3u8'), type: 'application/vnd.apple.mpegurl', label: 'auto', codec: 'hls', size: null, bitrate: null },
      { src: mediaUrl('/media/sample.mp4'), type: 'video/mp4', label: '360p', codec: 'h264', size: 90080, bitrate: null },
    ],
    poster: `https://poster.videooptimizer.eu/media/poster/${v.uuid}.svg`,
    posterSrcset: [{ width: 480, height: 270, url: `https://poster.videooptimizer.eu/media/poster/${v.uuid}.svg` }],
    tracks,
    title: v.title, duration: v.duration, resolution: v.resolution, views: v.views, uploadDate: v.created_at,
  };
}

const svg = (label, color) => `<svg xmlns="http://www.w3.org/2000/svg" width="480" height="270" viewBox="0 0 480 270"><rect width="480" height="270" fill="${color}"/><text x="240" y="145" font-size="28" fill="#fff" text-anchor="middle" font-family="sans-serif">${label}</text></svg>`;

async function body(req) {
  const chunks = [];
  for await (const c of req) chunks.push(c);
  return Buffer.concat(chunks);
}

function serveFile(req, res, file, type) {
  if (!fs.existsSync(file)) { res.writeHead(404); res.end(); return; }
  const size = fs.statSync(file).size;
  const range = /^bytes=(\d*)-(\d*)$/.exec(req.headers.range || '');
  if (range) {
    const start = range[1] === '' ? 0 : Number(range[1]);
    const end = range[2] === '' ? size - 1 : Math.min(Number(range[2]), size - 1);
    res.writeHead(206, { 'Content-Type': type, 'Content-Range': `bytes ${start}-${end}/${size}`, 'Accept-Ranges': 'bytes', 'Content-Length': end - start + 1 });
    fs.createReadStream(file, { start, end }).pipe(res);
    return;
  }
  res.writeHead(200, { 'Content-Type': type, 'Content-Length': size, 'Accept-Ranges': 'bytes' });
  fs.createReadStream(file).pipe(res);
}

const handler = async (req, res) => {
  const url = new URL(req.url, 'http://fake.local');
  const p = url.pathname;
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, PUT, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', '*');
  res.setHeader('Access-Control-Expose-Headers', 'ETag, Content-Range, Accept-Ranges');
  if (req.method === 'OPTIONS') { res.writeHead(204); res.end(); return; }

  // ---- test control
  if (p === '/__fake/reset') { reset(); return json(res, 200, { ok: true }); }
  if (p === '/__fake/mode') { mode = { ...mode, ...JSON.parse((await body(req)).toString() || '{}') }; return json(res, 200, mode); }
  if (p === '/__fake/calls') return json(res, 200, calls);
  if (p === '/__fake/remove') { const { uuid } = JSON.parse((await body(req)).toString() || '{}'); state.videos = state.videos.filter((v) => v.uuid !== uuid); return json(res, 200, { ok: true }); }
  if (p === '/__fake/health') return json(res, 200, { ok: true });

  // ---- media + storage
  if (p === '/media/sample.mp4') return serveFile(req, res, path.join(here, 'media/sample.mp4'), 'video/mp4');
  if (p.startsWith('/media/hls/')) {
    const name = path.basename(p);
    return serveFile(req, res, path.join(here, 'media/hls', name), name.endsWith('.m3u8') ? 'application/vnd.apple.mpegurl' : 'video/mp2t');
  }
  let m;
  if ((m = /^\/media\/(poster|thumb)\/(?:([\w-]+)\.svg|([\w-]+)\/(\d+)\.svg)$/.exec(p))) {
    res.writeHead(200, { 'Content-Type': 'image/svg+xml', 'Cache-Control': 'no-store' });
    return res.end(svg((m[2] || m[3]).slice(-4) + (m[4] ? ` #${m[4]}` : ''), m[4] ? ['#8347EA', '#2a7a5b', '#a35a00', '#31578a'][Number(m[4]) % 4] : '#4a2f8f'));
  }
  if (p === '/media/subtitle.vtt') { res.writeHead(200, { 'Content-Type': 'text/vtt' }); return res.end('WEBVTT\n\n00:00.000 --> 00:02.000\nHello\n'); }
  if ((m = /^\/embed-page\/([\w-]+)$/.exec(p))) { res.writeHead(200, { 'Content-Type': 'text/html' }); return res.end(`<!doctype html><title>embed ${m[1]}</title><video controls src="/media/sample.mp4" style="width:100%"></video>`); }
  if (p.startsWith('/storage/')) {
    calls.push({ method: req.method, path: p });
    if (req.method !== 'PUT') { res.writeHead(405); return res.end(); }
    const data = await body(req);
    res.writeHead(200, { ETag: `"e2e-${data.length}"` });
    return res.end();
  }

  // ---- API
  if (!p.startsWith('/api/v1/')) { res.writeHead(404); return res.end(); }
  // Browser reads without a token (the real API redirects these to the CDN).
  if ((m = /^\/api\/v1\/videos\/([\w-]+)\/thumbnails\/(\d+)$/.exec(p)) && req.method === 'GET') { res.writeHead(302, { Location: mediaUrl(`/media/thumb/${m[1]}/${m[2]}.svg`) }); return res.end(); }
  if ((m = /^\/api\/v1\/videos\/([\w-]+)\/hls\/master\.m3u8$/.exec(p)) && req.method === 'GET') { res.writeHead(302, { Location: mediaUrl('/media/hls/index.m3u8') }); return res.end(); }
  const api = p.slice('/api/v1'.length);
  const raw = ['POST', 'PATCH', 'PUT'].includes(req.method) ? await body(req) : Buffer.alloc(0);
  let data = {};
  if ((req.headers['content-type'] || '').includes('json') && raw.length) { try { data = JSON.parse(raw.toString()); } catch { return apiError(res, 400, 'invalid_json', 'Invalid JSON'); } }
  calls.push({ method: req.method, path: api + url.search, body: data });

  if (mode.status) return apiError(res, mode.status, 'e2e_forced', 'Forced failure');
  if (mode.reject || !(req.headers.authorization || '').startsWith('Bearer ')) return apiError(res, 401, 'unauthorized', 'Invalid or missing API token');
  refreshProcessing();

  const send = (d) => json(res, 200, { data: d });
  const libById = (id) => state.libraries.find((l) => l.id === id);
  const vidById = (id) => state.videos.find((v) => v.uuid === id);

  if (req.method === 'GET' && api === '/libraries') return json(res, 200, page(state.libraries.map((l) => ({ ...l, video_count: state.videos.filter((v) => v.library_id === l.id).length })), url));
  if (req.method === 'POST' && api === '/libraries') {
    const lib = { id: crypto.randomUUID(), name: data.name, description: data.description ?? null, codec: data.codec || 'h264', resolutions: data.resolutions || '360p,720p', encoding_quality: data.encoding_quality || 'performance', video_count: 0, storage_usage: 0, media_managed: true, created_at: now(), updated_at: now(), available_codecs: ['h264'], available_resolutions: ['360p', '480p', '720p', '1080p'] };
    state.libraries.push(lib);
    return send(lib);
  }
  if ((m = /^\/libraries\/([\w-]+)$/.exec(api))) {
    const lib = libById(m[1]);
    if (!lib) return apiError(res, 404, 'not_found', 'Library not found');
    if (req.method === 'GET') return send({ ...lib, video_count: state.videos.filter((v) => v.library_id === lib.id).length });
    if (req.method === 'PATCH') { Object.assign(lib, data, { updated_at: now() }); return send(lib); }
    if (req.method === 'DELETE') { state.libraries = state.libraries.filter((l) => l !== lib); state.videos = state.videos.filter((v) => v.library_id !== lib.id); res.writeHead(204); return res.end(); }
  }
  if ((m = /^\/libraries\/([\w-]+)\/reprocess$/.exec(api)) && req.method === 'POST') return send({ queued: state.videos.filter((v) => v.library_id === m[1]).length });
  if (req.method === 'GET' && api === '/encodings') return json(res, 200, {
    codecs: [{ key: 'h264', label: 'H.264', access: 'included', available: true }, { key: 'h265', label: 'H.265/HEVC', access: 'addon', available: false }],
    resolutions: ['360p', '480p', '720p', '1080p'].map((k) => ({ key: k, label: k, access: 'included', available: true })),
  });
  if (req.method === 'GET' && api === '/savings') return send({ traffic_available: false, compression: { videos: 5, original_bytes: 10485760, encoded_bytes: 3145728, reduced_percent: 70 }, range: null, all_time: null });
  if (req.method === 'GET' && api === '/tags') return json(res, 200, { data: [...new Set([...state.tags, ...state.videos.flatMap((v) => v.tags)])].sort().map((name) => ({ name, video_count: state.videos.filter((v) => v.tags.includes(name)).length })) });
  if (api === '/subtitle-languages') {
    if (req.method === 'GET') return send(state.languages);
    if (req.method === 'POST') { if (state.languages.some((l) => l.code === data.code)) return apiError(res, 409, 'conflict', 'Language exists'); state.languages.push({ code: data.code, label: data.label || data.code, video_count: 0 }); return send({ code: data.code, label: data.label || data.code }); }
  }
  if ((m = /^\/subtitle-languages\/([\w-]+)$/.exec(api)) && req.method === 'DELETE') { state.languages = state.languages.filter((l) => l.code !== m[1]); res.writeHead(204); return res.end(); }

  // videos
  if (req.method === 'GET' && api === '/videos') {
    let items = state.videos.filter((v) => !url.searchParams.get('library_id') || v.library_id === url.searchParams.get('library_id'));
    const tags = (url.searchParams.get('tags') || '').split(',').filter(Boolean);
    items = items.filter((v) => tags.every((t) => v.tags.includes(t)));
    const out = page(items.map(withUrls), url);
    return json(res, 200, out);
  }
  if (req.method === 'POST' && api === '/videos') {
    // The real API refuses video platform pages (server/utils/urlIngest.ts) with this body.
    const host = (() => { try { return new URL(String(data.source_url || '')).hostname.replace(/\.$/, '').toLowerCase(); } catch { return ''; } })();
    if (/(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be)$/.test(host)) {
      return json(res, 400, { statusCode: 400, message: 'source_url is a YouTube page, not a video file.', data: { code: 'source_url_video_platform', platform: 'youtube' } });
    }
    const v = { uuid: crypto.randomUUID(), title: data.title || 'Imported video', status: 'processing', ready: false, error: null, duration: 0, resolution: '', views: 0, poster: { source: 'thumbnail', custom_status: 'none' }, library_id: data.library_id || data.libraryId, options: {}, metadata: data.metadata || {}, tags: data.tags || [], created_at: now() };
    state.videos.unshift(v); state.ready_at[v.uuid] = Date.now() + 1500;
    return json(res, 202, { data: { uuid: v.uuid, status: 'processing' } });
  }
  if (req.method === 'POST' && api === '/videos/upload/initiate') {
    const id = crypto.randomUUID();
    state.uploads[id] = data;
    return send({ uuid: id, key: `uploads/${id}`, uploadId: `up-${id}`, partSize: 5 * 1024 * 1024, parts: [{ partNumber: 1, url: `https://object-storage.scale.sc/storage/${id}/part/1` }] });
  }
  if (req.method === 'POST' && api === '/videos/upload/complete') {
    const session = state.uploads[(data.key || '').replace('uploads/', '')] || {};
    const uuid = (data.key || '').replace('uploads/', '') || crypto.randomUUID();
    const v = { uuid, title: data.title || session.filename || 'Uploaded video', status: 'processing', ready: false, error: null, duration: 0, resolution: '', views: 0, poster: { source: 'thumbnail', custom_status: 'none' }, library_id: session.libraryId, options: {}, metadata: data.metadata || {}, tags: data.tags || [], created_at: now() };
    state.videos.unshift(v); state.ready_at[v.uuid] = Date.now() + 1500;
    return send({ uuid, status: 'processing' });
  }
  if ((m = /^\/videos\/([^/]+)$/.exec(api))) {
    if (!uuidRe.test(m[1])) return apiError(res, 400, 'invalid_request', 'Invalid video id');
    const v = vidById(m[1]);
    if (!v) return apiError(res, 404, 'not_found', 'Video not found');
    if (req.method === 'GET') return send({ ...withUrls(v), renditions: [{ quality: '360p', codec: 'h264', format: 'mp4' }] });
    if (req.method === 'PATCH') {
      if (data.title !== undefined) v.title = data.title;
      if (data.tags !== undefined) v.tags = data.tags;
      if (data.metadata !== undefined) { for (const [k, val] of Object.entries(data.metadata)) { if (val === null) delete v.metadata[k]; else v.metadata[k] = val; } }
      return send(withUrls(v));
    }
    if (req.method === 'DELETE') { state.videos = state.videos.filter((x) => x !== v); res.writeHead(204); return res.end(); }
  }
  if ((m = /^\/embed\/([\w-]+)$/.exec(api)) && req.method === 'GET') {
    const v = vidById(m[1]);
    const e = v && embedFor(v);
    return e ? send(e) : apiError(res, 404, 'not_found', 'Video not found');
  }
  if ((m = /^\/videos\/([\w-]+)\/thumbnails$/.exec(api)) && req.method === 'GET') {
    if (!vidById(m[1])) return apiError(res, 404, 'not_found', 'Video not found');
    return send({ thumbnails: [0, 1, 2, 3, 4].map((i) => ({ index: i, url: mediaUrl(`/media/thumb/${m[1]}/${i}.svg`) })) });
  }
  if ((m = /^\/videos\/([\w-]+)\/thumbnails\/(\d+)$/.exec(api)) && req.method === 'GET') { res.writeHead(302, { Location: mediaUrl(`/media/thumb/${m[1]}/${m[2]}.svg`) }); return res.end(); }
  if ((m = /^\/videos\/([\w-]+)\/thumbnail$/.exec(api)) && req.method === 'POST') return send({ ok: true });
  if ((m = /^\/videos\/([\w-]+)\/poster\/initiate$/.exec(api)) && req.method === 'POST') return send({ uploadUrl: `https://object-storage.scale.sc/storage/poster/${m[1]}`, key: `posters/${m[1]}` });
  if ((m = /^\/videos\/([\w-]+)\/poster\/complete$/.exec(api)) && req.method === 'POST') { const v = vidById(m[1]); if (v) v.poster = { source: 'custom', custom_status: 'ready' }; return send({ ok: true }); }
  if ((m = /^\/videos\/([\w-]+)\/poster\/select$/.exec(api)) && req.method === 'POST') { const v = vidById(m[1]); if (v) v.poster = { source: 'thumbnail', custom_status: 'none' }; return send({ ok: true }); }
  if ((m = /^\/videos\/([\w-]+)\/poster$/.exec(api)) && req.method === 'DELETE') { const v = vidById(m[1]); if (v) v.poster = { source: 'thumbnail', custom_status: 'none' }; res.writeHead(204); return res.end(); }
  if ((m = /^\/videos\/([\w-]+)\/subtitles$/.exec(api))) {
    if (req.method === 'GET') return send(state.subtitles[m[1]] || []);
    if (req.method === 'POST') {
      const text = raw.toString('latin1');
      const field = (name) => new RegExp(`name="${name}"\\r\\n\\r\\n([^\\r]*)`).exec(text)?.[1] || '';
      const language = field('language');
      const track = { language, label: state.languages.find((l) => l.code === language)?.label || language, kind: field('kind') || 'subtitles', is_default: field('is_default') === 'true', cue_count: 1, source_format: 'vtt' };
      state.subtitles[m[1]] = [...(state.subtitles[m[1]] || []).filter((t) => t.language !== language), track];
      return send(track);
    }
  }
  if ((m = /^\/videos\/([\w-]+)\/subtitles\/([\w-]+)$/.exec(api))) {
    if (req.method === 'GET') { res.writeHead(200, { 'Content-Type': 'text/vtt' }); return res.end('WEBVTT\n\n00:00.000 --> 00:02.000\nHello\n'); }
    if (req.method === 'DELETE') { state.subtitles[m[1]] = (state.subtitles[m[1]] || []).filter((t) => t.language !== m[2]); res.writeHead(204); return res.end(); }
  }
  return apiError(res, 404, 'not_found', `No fake route for ${req.method} ${api}`);
};

http.createServer(handler).listen(PORT, '0.0.0.0', () => console.log(`fake VideoOptimizer API (http) on port ${PORT}`));
https.createServer({ key: fs.readFileSync(path.join(here, 'certs/key.pem')), cert: fs.readFileSync(path.join(here, 'certs/cert.pem')) }, handler)
  .listen(TLS_PORT, '0.0.0.0', () => console.log(`fake VideoOptimizer API (https, for the browser) on port ${TLS_PORT}`));
