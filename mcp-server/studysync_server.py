
"""StudySync MCP server with secure browser account bridge.

The server calls the StudySync PHP API.
It never accesses the database directly.
"""

import base64
import hashlib
import hmac
import json
import os
import re
import threading
import time
import urllib.error
import urllib.request

from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

from mcp.server.fastmcp import FastMCP


# --------------------------------------------------
# Configuration
# --------------------------------------------------

BASE_URL = os.environ.get(
    "STUDYSYNC_URL",
    "http://127.0.0.1/StudySync"
).rstrip("/")

PROJECT_ROOT = Path(__file__).resolve().parent.parent
SECRET_FILE = PROJECT_ROOT / "config" / "mcp_bridge_secret.json"

LISTENER_HOST = "127.0.0.1"
LISTENER_PORT = 8765
ALLOWED_ORIGIN = "http://localhost"

# Browser bridge authentication is always mandatory.
# Static API token authentication is disabled.
BRIDGE_REQUIRED = True

mcp = FastMCP("StudySync")

bridge_lock = threading.RLock()
active_ticket = None
used_nonces = {}


# --------------------------------------------------
# Bridge secret
# --------------------------------------------------

def load_secret():
    try:
        data = json.loads(
            SECRET_FILE.read_text(encoding="utf-8")
        )

        secret = data["secret"]

        if not isinstance(secret, str) or len(secret) < 32:
            raise ValueError("Invalid bridge secret.")

        return secret.encode("utf-8")

    except Exception as error:
        raise RuntimeError(
            "Could not load config/mcp_bridge_secret.json."
        ) from error


BRIDGE_SECRET = load_secret()


# --------------------------------------------------
# Ticket verification
# --------------------------------------------------

def decode_ticket(ticket):

    if not isinstance(ticket, str) or ticket.count(".") != 1:
        raise ValueError("Invalid bridge ticket.")

    encoded, supplied_signature = ticket.split(".", 1)

    if not encoded or not re.fullmatch(
        r"[A-Za-z0-9_-]+",
        encoded
    ):
        raise ValueError("Invalid ticket encoding.")

    if not re.fullmatch(
        r"[a-fA-F0-9]{64}",
        supplied_signature
    ):
        raise ValueError("Invalid ticket signature.")

    expected_signature = hmac.new(
        BRIDGE_SECRET,
        encoded.encode("ascii"),
        hashlib.sha256
    ).hexdigest()

    if not hmac.compare_digest(
        supplied_signature,
        expected_signature
    ):
        raise ValueError("Invalid ticket signature.")

    padding = "=" * (-len(encoded) % 4)

    raw = base64.urlsafe_b64decode(
        encoded + padding
    )

    payload = json.loads(
        raw.decode("utf-8")
    )

    if not isinstance(payload, dict):
        raise ValueError("Invalid ticket payload.")

    uid = payload.get("uid")
    bridge_id = payload.get("bid")
    expires = payload.get("exp")
    nonce = payload.get("nonce")

    if type(uid) is not int or uid <= 0:
        raise ValueError("Invalid account.")

    if not isinstance(bridge_id, str) or not re.fullmatch(
        r"[a-f0-9]{64}",
        bridge_id
    ):
        raise ValueError("Invalid browser session.")

    if type(expires) is not int:
        raise ValueError("Invalid expiry.")

    now = int(time.time())

    if expires <= now or expires > now + 90:
        raise ValueError("Ticket expired or invalid.")

    if not isinstance(nonce, str) or not re.fullmatch(
        r"[a-f0-9]{32}",
        nonce
    ):
        raise ValueError("Invalid nonce.")

    return {
        "uid": uid,
        "bid": bridge_id,
        "exp": expires,
        "nonce": nonce,
        "ticket": ticket,
    }


def activate_ticket(ticket):

    global active_ticket

    decoded = decode_ticket(ticket)
    now = int(time.time())

    with bridge_lock:

        expired = [
            nonce
            for nonce, expiry in used_nonces.items()
            if expiry <= now
        ]

        for nonce in expired:
            used_nonces.pop(nonce, None)

        nonce = decoded["nonce"]

        if nonce in used_nonces:
            raise ValueError("Ticket already used.")

        used_nonces[nonce] = decoded["exp"]

        active_ticket = decoded


def clear_ticket():

    global active_ticket

    with bridge_lock:
        active_ticket = None


# --------------------------------------------------
# Authentication headers
# --------------------------------------------------

def get_auth_headers():

    with bridge_lock:

        current = active_ticket

        if current and current["exp"] > int(time.time()):
            return {
                "X-StudySync-Bridge": current["ticket"]
            }

        if current:
            clear_ticket()

    raise RuntimeError(
        "No active browser session. "
        "Open StudySync and sign in first."
    )


# --------------------------------------------------
# Local browser bridge listener
# --------------------------------------------------

class BridgeHandler(BaseHTTPRequestHandler):

    def log_message(self, format, *args):
        # Never log tickets or sensitive request data.
        return

    def send_json(self, status, data):

        body = json.dumps(data).encode("utf-8")

        self.send_response(status)

        self.send_header(
            "Content-Type",
            "application/json; charset=utf-8"
        )

        self.send_header(
            "Content-Length",
            str(len(body))
        )

        self.send_header(
            "Cache-Control",
            "no-store"
        )

        self.send_header(
            "X-Content-Type-Options",
            "nosniff"
        )

        self.send_header(
            "Access-Control-Allow-Origin",
            ALLOWED_ORIGIN
        )

        self.send_header(
            "Vary",
            "Origin"
        )

        self.end_headers()

        self.wfile.write(body)

    def valid_request(self):

        return (
            self.headers.get("Origin") == ALLOWED_ORIGIN
            and self.headers.get("Host")
            == f"{LISTENER_HOST}:{LISTENER_PORT}"
        )

    def do_OPTIONS(self):

        if not self.valid_request():
            self.send_error(403)
            return

        self.send_response(204)

        self.send_header(
            "Access-Control-Allow-Origin",
            ALLOWED_ORIGIN
        )

        self.send_header(
            "Access-Control-Allow-Methods",
            "POST, OPTIONS"
        )

        self.send_header(
            "Access-Control-Allow-Headers",
            "Content-Type"
        )

        self.send_header(
            "Access-Control-Max-Age",
            "300"
        )

        self.send_header(
            "Vary",
            "Origin"
        )

        self.end_headers()

    def do_POST(self):

        if not self.valid_request():
            self.send_json(
                403,
                {
                    "success": False,
                    "message": "Request denied."
                }
            )
            return

        if self.path not in ("/activate", "/clear"):
            self.send_json(
                404,
                {
                    "success": False,
                    "message": "Not found."
                }
            )
            return

        if self.headers.get(
            "Content-Type", ""
        ).split(";")[0].strip() != "application/json":

            self.send_json(
                415,
                {
                    "success": False,
                    "message": "JSON required."
                }
            )
            return

        try:

            length = int(
                self.headers.get("Content-Length", "0")
            )

            if length <= 0 or length > 8192:
                raise ValueError("Invalid request size.")

            body = self.rfile.read(length)

            payload = json.loads(
                body.decode("utf-8")
            )

            if not isinstance(payload, dict):
                raise ValueError("Invalid JSON.")

            if self.path == "/clear":

                clear_ticket()

                self.send_json(
                    200,
                    {"success": True}
                )
                return

            ticket = payload.get("ticket")

            if not isinstance(ticket, str):
                raise ValueError("Ticket missing.")

            activate_ticket(ticket)

            self.send_json(
                200,
                {"success": True}
            )

        except Exception:

            self.send_json(
                401,
                {
                    "success": False,
                    "message": "Request rejected."
                }
            )


# --------------------------------------------------
# Start local listener
# --------------------------------------------------

def start_bridge_listener():

    server = ThreadingHTTPServer(
        (LISTENER_HOST, LISTENER_PORT),
        BridgeHandler
    )

    server.daemon_threads = True

    thread = threading.Thread(
        target=server.serve_forever,
        daemon=True
    )

    thread.start()

    return server


# --------------------------------------------------
# StudySync PHP API
# --------------------------------------------------

def call(action: str, **args) -> dict:

    payload = {
        "action": action
    }

    payload.update({
        key: value
        for key, value in args.items()
        if value is not None and value != ""
    })

    headers = {
        "Content-Type": "application/json",
        **get_auth_headers(),
    }

    request = urllib.request.Request(
        BASE_URL + "/api/mcp.php",
        data=json.dumps(payload).encode("utf-8"),
        method="POST",
        headers=headers,
    )

    try:

        with urllib.request.urlopen(
            request,
            timeout=15
        ) as response:

            body = json.load(response)

    except urllib.error.HTTPError as error:

        try:
            body = json.load(error)

        except Exception:
            raise RuntimeError(
                f"StudySync returned HTTP {error.code}."
            )

    except urllib.error.URLError as error:

        raise RuntimeError(
            "Could not reach StudySync. "
            "Is Apache running?"
        ) from error

    if not isinstance(body, dict) or not body.get("success"):

        message = (
            body.get("message", "The request failed.")
            if isinstance(body, dict)
            else "Invalid response from StudySync."
        )

        raise RuntimeError(message)

    return body.get("data", {})


# --------------------------------------------------
# MCP tools — all original 9 tools preserved
# --------------------------------------------------

@mcp.tool()
def list_subjects() -> dict:
    """List the student's subjects."""
    return call("list_subjects")


@mcp.tool()
def list_assignments(
    status: str = "",
    priority: str = "",
    subject: str = "",
    search: str = "",
    limit: int = 20,
) -> dict:
    """List assignments with optional filters."""
    return call(
        "list_assignments",
        status=status,
        priority=priority,
        subject=subject,
        search=search,
        limit=limit,
    )


@mcp.tool()
def upcoming_deadlines(days: int = 7) -> dict:
    """Show upcoming and overdue assignments."""
    return call(
        "upcoming_deadlines",
        days=days
    )


@mcp.tool()
def crunch_alerts() -> dict:
    """Find days when assignment deadlines create a heavy workload."""
    return call("crunch_alerts")


@mcp.tool()
def add_assignment(
    title: str,
    subject: str,
    due_date: str,
    priority: str = "medium",
    description: str = "",
) -> dict:
    """Add an assignment. Confirm details before adding."""
    return call(
        "add_assignment",
        title=title,
        subject=subject,
        due_date=due_date,
        priority=priority,
        description=description,
    )


@mcp.tool()
def set_assignment_status(
    assignment_id: int,
    status: str
) -> dict:
    """Change an assignment's status using an ID from list_assignments."""
    return call(
        "set_assignment_status",
        assignment_id=assignment_id,
        status=status,
    )


@mcp.tool()
def delete_assignment(
    assignment_id: int
) -> dict:
    """Delete an assignment only after explicit user confirmation."""
    return call(
        "delete_assignment",
        assignment_id=assignment_id,
    )


@mcp.tool()
def study_summary() -> dict:
    """Get assignment counts and completion percentage."""
    return call("study_summary")


@mcp.tool()
def study_recommendations() -> dict:
    """Get the top five assignments to work on first."""
    return call("study_recommendations")


# --------------------------------------------------
# Run MCP server
# --------------------------------------------------

if __name__ == "__main__":

    bridge_server = start_bridge_listener()

    try:
        mcp.run(transport="stdio")

    finally:
        clear_ticket()
        bridge_server.shutdown()
