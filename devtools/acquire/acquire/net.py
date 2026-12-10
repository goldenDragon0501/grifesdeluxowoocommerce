"""Polite HTTP client: per-host throttling, retries with backoff, and a hard stop when a site refuses access.

It sends the same headers a normal browser visit sends (User-Agent, Accept-Language, and the page the image is shown
on as Referer). It does not solve CAPTCHAs, rotate identities, spoof cookies or otherwise work around access controls:
when a host keeps refusing requests it raises Blocked and the caller stops, leaving the work resumable.
"""
import random, threading, time
from urllib.parse import urlsplit

import requests


class Blocked(Exception):
    """The host refused access (security policy, forbidden, login/access code required)."""


class FetchError(Exception):
    """The resource could not be fetched after all retries (or does not exist)."""


BLOCK_CODES = {401, 403, 451, 567}
RETRY_CODES = {408, 425, 429, 500, 502, 503, 504, 520, 521, 522, 524}


class Client:
    def __init__(self, cfg, log=print):
        self.session = requests.Session()
        self.session.headers.update({
            "User-Agent": cfg.get("user_agent") or "Mozilla/5.0",
            "Accept-Language": "en-US,en;q=0.8",
        })
        self.default_delay = float(cfg.get("request_delay_s", 1.5))
        self.host_delay = {k: float(v) for k, v in (cfg.get("host_delay_s") or {}).items()}
        self.retries = int(cfg.get("max_retries", 4))
        self.timeout = float(cfg.get("timeout_s", 40))
        self.log = log
        self._next = {}
        self._lock = threading.Lock()
        self.requests_made = 0

    def _throttle(self, host):
        delay = self.host_delay.get(host, self.default_delay)
        with self._lock:
            now = time.monotonic()
            slot = max(now, self._next.get(host, 0.0))
            self._next[host] = slot + delay
        if slot > now:
            time.sleep(slot - now)

    def get(self, url, referer=None, stream=False):
        host = urlsplit(url).hostname or ""
        headers = {"Referer": referer} if referer else {}
        last = "no attempt"
        refusals = 0
        for attempt in range(self.retries + 1):
            self._throttle(host)
            try:
                r = self.session.get(url, headers=headers, timeout=self.timeout, stream=stream)
                self.requests_made += 1
            except requests.RequestException as e:
                last = f"{type(e).__name__}"
            else:
                if r.status_code == 200:
                    return r
                last = f"HTTP {r.status_code}"
                r.close()
                if r.status_code in (404, 410):
                    raise FetchError(f"{last} for {url}")
                if r.status_code in BLOCK_CODES:
                    refusals += 1
                    if refusals >= 2:
                        raise Blocked(f"{host} refused access ({last}). Stopped instead of forcing access; "
                                      f"resume later or check whether this content needs permission.")
                elif r.status_code not in RETRY_CODES:
                    raise FetchError(f"{last} for {url}")
            if attempt < self.retries:
                wait = min(90.0, 3.0 * (2 ** attempt)) + random.random()
                self.log(f"retry {attempt + 1}/{self.retries} for {host} after {last}; waiting {wait:.0f}s", "debug")
                time.sleep(wait)
        raise FetchError(f"{last} for {url} after {self.retries + 1} attempts")
