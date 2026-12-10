"""Frame extraction from videos with the Chrome already installed (no extra decoder package).

Chrome headless opens a private page on a temporary 127.0.0.1 server, decodes the video, seeks to several positions and
copies each frame at the video's own resolution (canvas -> JPEG). The frames are unaltered stills of the original video;
the sharpest one is proposed as the video's thumbnail.
"""
import base64, json, os, shutil, subprocess, tempfile, threading
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer

VIDEO_EXT = (".mp4", ".mov", ".m4v", ".webm")
CHROME_CANDIDATES = [r"C:\Program Files\Google\Chrome\Application\chrome.exe",
                     r"C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
                     r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"]

PAGE = """<!doctype html><meta charset="utf-8"><body><script>
(async () => {
  try {
    const blob = await (await fetch("v%(ext)s")).blob();
    const v = document.createElement("video");
    v.muted = true; v.preload = "auto"; v.src = URL.createObjectURL(blob);
    await new Promise((ok, bad) => { v.onloadeddata = ok; v.onerror = () => bad(new Error("cannot decode video")); });
    const frames = [];
    for (const f of %(positions)s) {
      v.currentTime = Math.max(0, Math.min(v.duration - 0.05, v.duration * f));
      await new Promise(ok => v.onseeked = ok);
      const c = document.createElement("canvas");
      c.width = v.videoWidth; c.height = v.videoHeight;
      c.getContext("2d").drawImage(v, 0, 0);
      frames.push({t: v.currentTime, data: c.toDataURL("image/jpeg", 0.92)});
    }
    await fetch("/result", {method: "POST", body: JSON.stringify({w: v.videoWidth, h: v.videoHeight, d: v.duration, frames})});
  } catch (e) { await fetch("/result", {method: "POST", body: JSON.stringify({error: String(e)})}); }
})();
</script>"""


class _Quiet(SimpleHTTPRequestHandler):
    def log_message(self, *a):
        pass


class _Collector(_Quiet):
    """Serves the page and the video; receives the decoded frames with POST /result."""
    box = None

    def do_POST(self):
        if self.path != "/result":
            self.send_error(404)
            return
        n = int(self.headers.get("Content-Length") or 0)
        self.box["data"] = self.rfile.read(n)
        self.send_response(204)
        self.end_headers()
        self.box["done"].set()


def chrome_path(cfg=None):
    p = (cfg or {}).get("chrome_path")
    for c in ([p] if p else []) + CHROME_CANDIDATES:
        if c and os.path.isfile(c):
            return c
    raise RuntimeError("Chrome/Edge not found; set chrome_path in config.json")


def sharpness(path):
    from PIL import Image, ImageFilter, ImageStat
    im = Image.open(path).convert("L")
    im.thumbnail((640, 640))
    return ImageStat.Stat(im.filter(ImageFilter.FIND_EDGES)).var[0]


def extract_frames(video, out_dir, stem=None, positions=(0.1, 0.3, 0.5, 0.7, 0.9), cfg=None, timeout=120):
    """-> {"frames": [paths], "thumb": sharpest path, "width", "height", "duration"}. Raises RuntimeError on failure."""
    os.makedirs(out_dir, exist_ok=True)
    stem = stem or os.path.splitext(os.path.basename(video))[0]
    ext = os.path.splitext(video)[1].lower() or ".mp4"
    tmp = tempfile.mkdtemp(prefix="acq-video-")
    srv = None
    try:
        shutil.copyfile(video, os.path.join(tmp, "v" + ext))
        with open(os.path.join(tmp, "index.html"), "w", encoding="utf-8") as f:
            f.write(PAGE % {"ext": ext, "positions": json.dumps(list(positions))})
        box = {"done": threading.Event(), "data": None}
        handler = type("H", (_Collector,), {"box": box})
        srv = ThreadingHTTPServer(("127.0.0.1", 0), partial(handler, directory=tmp))
        threading.Thread(target=srv.serve_forever, daemon=True).start()
        url = f"http://127.0.0.1:{srv.server_address[1]}/index.html"
        profile = os.path.join(tmp, "profile")
        cmd = [chrome_path(cfg), "--headless=new", "--disable-gpu", "--mute-audio", "--no-first-run",
               "--no-default-browser-check", f"--user-data-dir={profile}", url]
        proc = subprocess.Popen(cmd, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            if not box["done"].wait(timeout):
                raise RuntimeError("Chrome did not return frames in time")
        finally:
            proc.kill()
            try:
                proc.wait(15)
            except subprocess.TimeoutExpired:
                pass
        out = json.loads(box["data"].decode("utf-8"))
        if out.get("error"):
            raise RuntimeError(f"cannot decode video: {out['error']}")
        paths = []
        for i, fr in enumerate(out["frames"], 1):
            data = base64.b64decode(fr["data"].split(",", 1)[1])
            p = os.path.join(out_dir, f"{stem}_frame{i}_{fr['t']:.1f}s.jpg")
            with open(p, "wb") as f:
                f.write(data)
            paths.append(p)
        if not paths:
            raise RuntimeError("video has no decodable frames")
        thumb = max(paths, key=sharpness)
        return {"frames": paths, "thumb": thumb, "width": out["w"], "height": out["h"], "duration": out["d"]}
    finally:
        if srv:
            srv.shutdown()
            srv.server_close()
        shutil.rmtree(tmp, ignore_errors=True)
