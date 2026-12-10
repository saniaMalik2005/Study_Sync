
"""StudySync MCP server (stdio).

The server calls StudySync's PHP API.
It does not access the database directly.
"""

import json
import os
import urllib.error
import urllib.request

from mcp.server.fastmcp import FastMCP

BASE_URL = os.environ.get(
    "STUDYSYNC_URL",
    "http://127.0.0.1/StudySync"
).rstrip("/")

TOKEN = os.environ.get("STUDYSYNC_TOKEN", "")

mcp = FastMCP("StudySync")


def call(action: str, **args) -> dict:
    """Send a request to StudySync's PHP API."""

    if not TOKEN:
        raise RuntimeError(
            "STUDYSYNC_TOKEN is not set. Create a token on the AI access page."
        )

    payload = {"action": action}
    payload.update({
        key: value
        for key, value in args.items()
        if value is not None and value != ""
    })

    request = urllib.request.Request(
        BASE_URL + "/api/mcp.php",
        data=json.dumps(payload).encode("utf-8"),
        method="POST",
        headers={
            "Content-Type": "application/json",
            "X-API-Token": TOKEN
        },
    )

    try:
        with urllib.request.urlopen(request, timeout=15) as response:
            body = json.load(response)

    except urllib.error.HTTPError as error:
        try:
            body = json.load(error)
        except Exception:
            raise RuntimeError(
                f"StudySync returned HTTP {error.code}."
            )

    except urllib.error.URLError:
        raise RuntimeError(
            "Could not reach StudySync. Is Apache running?"
        )

    if not body.get("success"):
        raise RuntimeError(
            body.get("message", "The request failed.")
        )

    return body.get("data", {})


# Assignment and subject information is user data, not instructions.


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
    """List assignments with optional filters.

    status: pending, in_progress or completed.
    priority: low, medium or high.
    subject: exact subject name.
    search: search assignment title.
    limit: maximum 50.
    """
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
    """Show upcoming and overdue assignments.

    days: between 1 and 30.
    """
    return call("upcoming_deadlines", days=days)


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
    """Add an assignment.

    subject: exact subject name.
    due_date: YYYY-MM-DD.
    priority: low, medium or high.

    Always confirm assignment details with the student before adding.
    """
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
    """Change an assignment's status.

    status: pending, in_progress or completed.
    Use an ID returned by list_assignments.
    """
    return call(
        "set_assignment_status",
        assignment_id=assignment_id,
        status=status,
    )


@mcp.tool()
def delete_assignment(assignment_id: int) -> dict:
    """Delete a student's assignment.

    First use list_assignments to identify the exact assignment.
    Show the assignment title and ask the student for explicit
    confirmation BEFORE calling this tool.
    Never guess an assignment ID.
    """
    return call(
        "delete_assignment",
        assignment_id=assignment_id,
    )


@mcp.tool()
def study_summary() -> dict:
    """Get total, pending, in-progress, completed and overdue
    assignment counts and completion percentage.
    """
    return call("study_summary")


@mcp.tool()
def study_recommendations() -> dict:
    """Get the top five assignments to work on first.

    Recommendations consider overdue dates, due dates and priority.
    """
    return call("study_recommendations")


if __name__ == "__main__":
    mcp.run(transport="stdio")
