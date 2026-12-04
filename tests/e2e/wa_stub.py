"""Stand-in for wa.me in browser tests: answers 204, which (like the WhatsApp app hand-off on desktop
Chrome) leaves the tab where it is. Serves HTTPS on 127.0.0.1:8443 with a throw-away certificate."""
import http.server, os, ssl, subprocess, tempfile
d = tempfile.mkdtemp()
subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-keyout", d + "/k", "-out", d + "/c", "-days", "1", "-subj", "/CN=wa.me"],
               check=True, capture_output=True)
class H(http.server.BaseHTTPRequestHandler):
    def do_GET(self): self.send_response(204); self.end_headers()
    def log_message(self, *a): pass
s = http.server.HTTPServer(("127.0.0.1", 8443), H)
c = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); c.load_cert_chain(d + "/c", d + "/k")
s.socket = c.wrap_socket(s.socket, server_side=True)
s.serve_forever()
