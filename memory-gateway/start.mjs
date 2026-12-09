/**
 * Per-user router in front of TencentDB Agent Memory.
 *
 * The open-source gateway keeps ONE memory store per process (recall and persona are not
 * filtered by user), so each ERP user gets their own gateway process and data directory.
 * Processes start on demand, listen on loopback only and stop after 20 idle minutes.
 *
 *   node start.mjs          (or: npm start)
 *
 * Settings come from ../config/ai.local.json: memory.token, memory.url, api_key, base_url.
 */
import http from "node:http";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import crypto from "node:crypto";
import { spawn } from "node:child_process";
import { fileURLToPath } from "node:url";

const HERE = path.dirname(fileURLToPath(import.meta.url));
const PKG = path.join(HERE, "node_modules", "@tencentdb-agent-memory", "memory-tencentdb");
const TSX = path.join(HERE, "node_modules", "tsx", "dist", "cli.mjs");
const DATA_ROOT = process.env.CALITRADE_MEMORY_DIR || path.join(os.homedir(), ".memory-tencentdb", "calitrade-ai");
const IDLE_MS = 20 * 60 * 1000;

const readConfig = () => {
  try { return JSON.parse(fs.readFileSync(path.join(HERE, "..", "config", "ai.local.json"), "utf8")); }
  catch { return {}; }
};

const TOKEN = readConfig().memory?.token;
if (!TOKEN) {
  console.error("No memory token. Run:  php database/ai_setup.php");
  process.exit(1);
}
const PORT = Number(new URL(readConfig().memory?.url || "http://127.0.0.1:8420").port) || 8420;

const workers = new Map(); // scope -> { proc, port, ready, lastUsed }

const freePort = () => new Promise((resolve, reject) => {
  const s = http.createServer();
  s.once("error", reject);
  s.listen(0, "127.0.0.1", () => { const { port } = s.address(); s.close(() => resolve(port)); });
});

async function healthy(port) {
  try { return (await fetch(`http://127.0.0.1:${port}/health`, { signal: AbortSignal.timeout(800) })).ok; }
  catch { return false; }
}

function worker(scope) {
  let w = workers.get(scope);
  if (w) { w.lastUsed = Date.now(); return w; }
  w = { lastUsed: Date.now(), proc: null, port: 0 };
  workers.set(scope, w);
  // A stopped worker must never remove a newer one that took over the same scope.
  const drop = () => { if (workers.get(scope) === w) workers.delete(scope); };
  w.ready = (async () => {
    w.port = await freePort();
    const cfg = readConfig();
    const dir = path.join(DATA_ROOT, scope);
    fs.mkdirSync(dir, { recursive: true });
    const env = { ...process.env, TDAI_DATA_DIR: dir, TDAI_GATEWAY_PORT: String(w.port), TDAI_GATEWAY_HOST: "127.0.0.1", TDAI_GATEWAY_API_KEY: TOKEN };
    // Memory extraction (L1-L3) needs an OpenAI-style chat endpoint; Gemini offers one.
    // Without a key the gateway still records and searches conversations (L0).
    const key = process.env.TDAI_LLM_API_KEY || process.env.GEMINI_API_KEY || cfg.api_key;
    if (key) {
      env.TDAI_LLM_API_KEY = key;
      env.TDAI_LLM_BASE_URL = process.env.TDAI_LLM_BASE_URL || `${(cfg.base_url || "https://generativelanguage.googleapis.com").replace(/\/$/, "")}/v1beta/openai`;
      env.TDAI_LLM_MODEL = process.env.TDAI_LLM_MODEL || "gemini-3.1-flash-lite";
    }
    if (w.stopped) throw new Error("stopped before start");
    const log = fs.openSync(path.join(dir, "gateway.log"), "w");
    w.proc = spawn(process.execPath, [TSX, "src/gateway/server.ts"], { cwd: PKG, env, stdio: ["ignore", log, log], windowsHide: true });
    fs.closeSync(log);
    w.proc.on("exit", () => { w.stopped = true; drop(); });
    const started = Date.now();
    for (let i = 0; i < 120 && !w.stopped; i++) {
      if (await healthy(w.port)) { console.log(`[${scope}] ready in ${Date.now() - started} ms`); return true; }
      await new Promise((r) => setTimeout(r, 500));
    }
    w.proc.kill();
    throw new Error("memory process did not start");
  })();
  w.ready.then(() => { w.isReady = true; }).catch((e) => { if (!w.stopped) console.error(`[${scope}] ${e.message}`); drop(); });
  return w;
}

const send = (res, code, body) => {
  res.writeHead(code, { "Content-Type": "application/json" });
  res.end(JSON.stringify(body));
};

const authorised = (req) => {
  const a = Buffer.from(req.headers.authorization || "");
  const b = Buffer.from(`Bearer ${TOKEN}`);
  return a.length === b.length && crypto.timingSafeEqual(a, b);
};

const kill = (w) => { w.stopped = true; w.proc?.kill(); };

async function forget(userId) {
  for (const [scope, w] of workers) {
    if (scope.startsWith(`u${userId}-`)) {
      await new Promise((r) => { if (!w.proc || w.proc.exitCode !== null) { kill(w); return r(); } w.proc.once("exit", r); kill(w); });
      workers.delete(scope);
    }
  }
  if (!fs.existsSync(DATA_ROOT)) return;
  for (const name of fs.readdirSync(DATA_ROOT)) {
    if (new RegExp(`^u${userId}-[a-z_]+$`).test(name)) fs.rmSync(path.join(DATA_ROOT, name), { recursive: true, force: true, maxRetries: 10, retryDelay: 200 });
  }
}

const ROUTES = new Set(["recall", "capture", "search/conversations", "search/memories", "session/end"]);

http.createServer(async (req, res) => {
  try {
    if (!authorised(req)) return send(res, 401, { error: "unauthorised" });
    if (req.method === "GET" && req.url === "/health") return send(res, 200, { status: "ok", active: workers.size });

    const del = req.url.match(/^\/u\/(\d+)$/);
    if (req.method === "DELETE" && del) { await forget(del[1]); return send(res, 200, { forgotten: true }); }

    const m = req.url.match(/^\/u\/(u\d+-[a-z_]+)\/(.+)$/);
    if (req.method !== "POST" || !m) return send(res, 404, { error: "not found" });
    const [, scope, route] = m;
    const w = worker(scope);
    if (route === "warm") return send(res, 200, { ready: !!w.isReady });
    if (!ROUTES.has(route)) return send(res, 404, { error: "not found" });

    // Nothing may stall a chat while a process is cold: reads give up, captures are queued.
    if (!w.isReady && route !== "capture") return send(res, 503, { error: "warming up" });
    const chunks = [];
    let size = 0;
    for await (const c of req) {
      size += c.length;
      if (size > 200_000) return send(res, 413, { error: "too large" });
      chunks.push(c);
    }
    const forward = () => fetch(`http://127.0.0.1:${w.port}/${route}`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Authorization: `Bearer ${TOKEN}` },
      body: Buffer.concat(chunks),
      signal: AbortSignal.timeout(60_000),
    });
    if (!w.isReady) {
      w.ready.then(() => { if (!w.stopped) return forward(); }).catch((e) => console.error(`[${scope}] queued capture lost: ${e.message}`));
      return send(res, 200, { queued: true });
    }
    const upstream = await forward();
    res.writeHead(upstream.status, { "Content-Type": "application/json" });
    res.end(await upstream.text());
  } catch (e) {
    if (!res.headersSent) send(res, 502, { error: e.message });
  }
}).listen(PORT, "127.0.0.1", () => console.log(`Calitrade memory router on http://127.0.0.1:${PORT}  (data: ${DATA_ROOT})`));

setInterval(() => {
  for (const [scope, w] of workers) {
    if (Date.now() - w.lastUsed > IDLE_MS) { kill(w); workers.delete(scope); }
  }
}, 60_000).unref();

const stop = () => { for (const w of workers.values()) kill(w); process.exit(0); };
process.on("SIGINT", stop);
process.on("SIGTERM", stop);
