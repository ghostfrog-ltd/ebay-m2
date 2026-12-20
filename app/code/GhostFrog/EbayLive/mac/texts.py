#!/usr/bin/python3
"""Sends Live Trading's texts as iMessages through Messages on this Mac.

Magento runs in a container and cannot reach Messages, so it posts each text here. This listens on this Mac only,
and only ever writes to the one recipient in config.json, whatever it is asked. It uses the iMessage account and no
other, so a text is never sent as a paid SMS. See README.md.
"""
import json
import subprocess
import sys
import time
from collections import deque
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

PORT = 47810
HOSTS = (f'host.docker.internal:{PORT}', f'127.0.0.1:{PORT}')
MAX_BYTES = 8000
MAX_CHARS = 1000
MAX_PER_HOUR = 20
# Shorter than Magento waits, so it is told of a failure instead of giving up on a text that still goes.
SEND_SECONDS = 20

# Some accounts give an error when asked their type, so each is tried in turn.
SCRIPT = '''
on run argv
    tell application "Messages"
        set found to missing value
        repeat with i from 1 to (count of accounts)
            try
                set a to account i
                if (service type of a as text) is "iMessage" and enabled of a and ¬
                    (connection status of a as text) is "connected" then
                    set found to a
                    exit repeat
                end if
            end try
        end repeat
        if found is missing value then error "Messages is not signed in to iMessage"
        send (item 2 of argv) to participant (item 1 of argv) of found
    end tell
end run
'''


def send(recipient, text):
    """Returns None when Messages took the text, else what went wrong."""
    try:
        done = subprocess.run(['/usr/bin/osascript', '-', recipient, text], input=SCRIPT, capture_output=True,
                              text=True, timeout=SEND_SECONDS)
    except subprocess.TimeoutExpired:
        return 'Messages did not answer. It may be waiting for you to allow it on the Mac'
    if done.returncode == 0:
        return None
    if '-1743' in done.stderr:
        return 'This Mac does not allow the helper to use Messages (System Settings, Privacy & Security, Automation)'
    return done.stderr.strip()[-200:] or 'Messages refused it'


class Texts(BaseHTTPRequestHandler):
    recipient = ''
    sender = staticmethod(send)
    sent = deque()
    last_error = None
    timeout = 5

    def do_GET(self):
        if self.allowed():
            self.answer(200, {'ok': True, 'last_error': Texts.last_error})

    def do_POST(self):
        if not self.allowed():
            return
        try:
            length = int(self.headers.get('Content-Length', ''))
            if not 0 < length <= MAX_BYTES:
                raise ValueError
            text = json.loads(self.rfile.read(length))['text']
            if not isinstance(text, str) or not text.strip():
                raise ValueError
        except (ValueError, KeyError, TypeError):
            self.answer(400, {'ok': False, 'error': 'Send {"text": "..."}'})
            return
        now = time.time()
        while Texts.sent and Texts.sent[0] < now - 3600:
            Texts.sent.popleft()
        if len(Texts.sent) >= MAX_PER_HOUR:
            Texts.last_error = f'More than {MAX_PER_HOUR} texts in an hour, so the rest were held back'
            self.answer(429, {'ok': False, 'error': Texts.last_error})
            return
        Texts.last_error = Texts.sender(Texts.recipient, text[:MAX_CHARS])
        if Texts.last_error is None:
            Texts.sent.append(now)
            self.answer(200, {'ok': True})
        else:
            self.answer(502, {'ok': False, 'error': Texts.last_error})
        self.log_message('%s', Texts.last_error or 'sent')

    def allowed(self):
        """Keeps web pages open on this Mac out: they cannot add this header, nor use these host names."""
        if self.headers.get('X-GhostFrog-Live') == '1' and self.headers.get('Host') in HOSTS:
            return True
        self.answer(403, {'ok': False, 'error': 'Not allowed'})
        return False

    def answer(self, status, data):
        body = json.dumps(data).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_request(self, code='-', size='-'):
        pass


if __name__ == '__main__':
    Texts.recipient = json.loads(Path(__file__).with_name('config.json').read_text())['recipient'].strip()
    if not Texts.recipient:
        sys.exit('config.json has no recipient')
    HTTPServer(('127.0.0.1', PORT), Texts).serve_forever()
