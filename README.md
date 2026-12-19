# Survos Agent Console

Keep a local review tab open across A2UI questions. The Stimulus controller polls for changes, preserves edits between polls and shows the last response and recent decisions. Image choices become a scrollable carousel only when they overflow. The server resolves submitted fields against the original A2UI form.

## Local use

For web use install `survos/tabler-bundle` and enable SurvosTablerBundle, SurvosKitBundle, TwigBundle and SurvosAgentConsoleBundle in a **local dev kernel only**. Install `@tabler/core/dist/css/tabler.min.css` via importmap. Missing Tabler setup returns HTTP 503 with setup instructions. The decision store works independently of Tabler. The default route prefix is `/agent-console`. The controller serves the host’s local Stimulus ESM file from `assets/vendor/@hotwired/stimulus/stimulus.index.js`. Bind to 127.0.0.1 and keep access logs private. The URL is a bearer capability.

Inject `Survos\AgentConsoleBundle\DecisionStore` into a CLI worker. Run the web server independently of the worker.

~~~php
$token = $store->session($threadId);
$id = $store->enqueue($token, $surfaceJson, [
    'color' => ['blue' => ['image' => $blueSamplePath]],
]);
$url = "http://127.0.0.1:8000/agent-console/$token/";
if ($store->seen($token) < time() - 90) {
    // Open $url locally or show it to the reviewer.
}
$action = $store->wait($token, $id);
~~~

Use a stable, host-provided thread ID. Only one pending question is allowed per thread. Wait returns the A2UI action or null on cancel and throws on expiry (600 seconds by default). Do not block the HTTP worker that serves the form. Use trusted host mappings for images, audio and references. Only the form JSON comes from the agent. Media URLs expire when the question closes.

History lives in plaintext under `var/agent-console/sessions.sqlite`. Keep it outside the document root. Stop all workers before removing the database to clear all history and invalidate links. The console records reviews only. There is no model telemetry or automatic execution.

From this package in mono run `../../vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests`.
