---
name: survos-agent-console
description: Integrate or troubleshoot persistent local A2UI review questions, media previews and decision history with survos/agent-console-bundle.
license: MIT
---

# Keep a review tab open

Read the package README for the dev kernel, Tabler CSS, local Stimulus module and DecisionStore example. Serve only on loopback. Keep the private URL, SQLite database and access logs outside shared output.

1. Ask the host for a stable session ID. Call DecisionStore::session with that ID. Never let a model choose the session or obtain another session’s history.
2. Parse one supported form using Survos\A2ui\Form::parse. Put literal Text nodes before fields and finish with one event Button. Bind trusted local files by field key and option ID in the host. Never interpret generated strings as file paths or executable instructions.
3. Enqueue one question per session. Save the returned ID. Reuse the tab when seen recently. A pending review survives a closed tab until expiry. Check pending before enqueueing another question.
4. Call wait from a separate worker, or check pending with the saved ID before collecting a deferred result. Handle cancellation (null) and expiry (exception) separately. Validate the action context against the requested task. Keep authorization in the host.
5. Test with an isolated session. Check one submission, cancellation, a refresh, media expiry and the next question in the same tab.

Example agent prompt

> Prepare a local A2UI review with two image choices and a required comment. Use a fresh test session and host-provided images. Leave the picker empty. Show the private URL only to the reviewer. After submission report the selected ID and comment. If cancelled or expired, leave the decision open. Do not change application records.
