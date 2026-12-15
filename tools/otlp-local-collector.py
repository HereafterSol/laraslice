#!/usr/bin/env python3
"""Minimal local OTLP/HTTP receiver for round-trip verification (not a
production collector). Enforces the collector wire contract strictly:
POST /v1/traces|metrics|logs only, JSON body with exactly that signal's
resource* key, spans carrying 32-hex traceId / 16-hex spanId / name.
Appends one JSON line per accepted payload to the output file.
Usage: otlp-local-collector.py [port] [output.jsonl]
"""
import json, re, sys
from http.server import BaseHTTPRequestHandler, HTTPServer

PORT = int(sys.argv[1]) if len(sys.argv) > 1 else 4318
OUT = sys.argv[2] if len(sys.argv) > 2 else "/tmp/otlp-received.jsonl"
SIGNALS = {"/v1/traces": "resourceSpans", "/v1/metrics": "resourceMetrics", "/v1/logs": "resourceLogs"}

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_POST(self):
        key = SIGNALS.get(self.path)
        if key is None:
            return self._reply(404, {"error": f"unknown OTLP path {self.path}"})
        try:
            body = json.loads(self.rfile.read(int(self.headers.get("Content-Length", 0))))
        except Exception:
            return self._reply(400, {"error": "invalid JSON"})
        if list(body.keys()) != [key]:
            return self._reply(400, {"error": f"expected only {key}, got {list(body.keys())}"})
        if key == "resourceSpans":
            for rs in body[key]:
                for ss in rs.get("scopeSpans", []):
                    for span in ss.get("spans", []):
                        if not re.fullmatch(r"[0-9a-f]{32}", span.get("traceId", "")):
                            return self._reply(400, {"error": "span traceId not 32-hex"})
                        if not re.fullmatch(r"[0-9a-f]{16}", span.get("spanId", "")):
                            return self._reply(400, {"error": "span spanId not 16-hex"})
                        if not span.get("name"):
                            return self._reply(400, {"error": "span name missing"})
        with open(OUT, "a") as f:
            f.write(json.dumps({"path": self.path, "body": body}) + "\n")
        return self._reply(200, {})  # Export*ServiceResponse
    def _reply(self, code, obj):
        data = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

if __name__ == "__main__":
    print(f"otlp-local-collector on 127.0.0.1:{PORT} -> {OUT}", flush=True)
    HTTPServer(("127.0.0.1", PORT), Handler).serve_forever()
