/*
 * WebMCP bridge.
 *
 * Assistants that run inside the browser can call tools that a page offers
 * through navigator.modelContext (the WebMCP proposal). This script asks the
 * site's own MCP endpoints which tools exist and offers each one to the
 * browser:
 *   - everyone gets the public tools from /mcp (read posts, comment, like, join)
 *   - the signed-in owner also gets the owner tools from /webmcp/owner, which
 *     use the owner's browser session instead of an OAuth token.
 *
 * Browsers without navigator.modelContext ignore all of this. The page still
 * carries the <script id="mcp-manifest"> block, so a crawler or an agent can
 * find the MCP endpoints and connect to them directly.
 */
(function () {
    'use strict';

    var manifestEl = document.getElementById('mcp-manifest');
    if (!manifestEl) return;

    var manifest;
    try {
        manifest = JSON.parse(manifestEl.textContent || '{}');
    } catch (e) {
        return;
    }

    var mc = navigator.modelContext;
    if (!mc || (typeof mc.registerTool !== 'function' && typeof mc.provideContext !== 'function')) {
        return;
    }

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var rpcId = 0;

    function rpc(endpoint, method, params, withSession) {
        var headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json, text/event-stream'
        };
        if (withSession && csrf) headers['X-CSRF-TOKEN'] = csrf;

        return fetch(endpoint, {
            method: 'POST',
            headers: headers,
            credentials: withSession ? 'same-origin' : 'omit',
            body: JSON.stringify({ jsonrpc: '2.0', id: ++rpcId, method: method, params: params || {} })
        }).then(function (res) {
            return res.text().then(function (text) {
                var data = parseBody(text);
                if (!res.ok && !data) {
                    throw new Error('The site answered ' + res.status + '.');
                }
                if (data && data.error) {
                    throw new Error(data.error.message || 'The site refused the request.');
                }
                return data ? data.result : null;
            });
        });
    }

    // Responses are JSON, or a short server-sent event stream with one JSON message.
    function parseBody(text) {
        text = (text || '').trim();
        if (!text) return null;
        if (text.charAt(0) === '{') {
            try { return JSON.parse(text); } catch (e) { return null; }
        }
        var lines = text.split(/\r?\n/);
        for (var i = lines.length - 1; i >= 0; i--) {
            if (lines[i].indexOf('data:') === 0) {
                try { return JSON.parse(lines[i].slice(5).trim()); } catch (e) { /* keep looking */ }
            }
        }
        return null;
    }

    function toWebTool(tool, endpoint, withSession, prefix) {
        var annotations = tool.annotations || {};
        return {
            name: prefix + tool.name,
            description: (tool.description || tool.name) + (withSession ? ' (owner tool, uses your signed-in session)' : ''),
            inputSchema: tool.inputSchema || { type: 'object', properties: {} },
            annotations: { readOnlyHint: !!annotations.readOnlyHint },
            execute: function (args) {
                return rpc(endpoint, 'tools/call', { name: tool.name, arguments: args || {} }, withSession)
                    .then(function (result) {
                        if (result && Array.isArray(result.content)) {
                            return { content: result.content, isError: !!result.isError };
                        }
                        return { content: [{ type: 'text', text: JSON.stringify(result) }] };
                    })
                    .catch(function (err) {
                        return { content: [{ type: 'text', text: String(err && err.message || err) }], isError: true };
                    });
            }
        };
    }

    function listTools(endpoint, withSession) {
        return rpc(endpoint, 'tools/list', {}, withSession)
            .then(function (result) { return (result && result.tools) || []; })
            .catch(function () { return []; });
    }

    var jobs = [listTools(manifest.public_endpoint, false)];
    if (manifest.webmcp_owner_endpoint) {
        jobs.push(listTools(manifest.webmcp_owner_endpoint, true));
    }

    Promise.all(jobs).then(function (lists) {
        var tools = [];
        var seen = {};

        (lists[0] || []).forEach(function (t) {
            var w = toWebTool(t, manifest.public_endpoint, false, '');
            seen[w.name] = true;
            tools.push(w);
        });
        (lists[1] || []).forEach(function (t) {
            // Owner tools that share a name with a public tool get an "owner_" prefix.
            var prefix = seen[t.name] ? 'owner_' : '';
            var w = toWebTool(t, manifest.webmcp_owner_endpoint, true, prefix);
            seen[w.name] = true;
            tools.push(w);
        });

        if (!tools.length) return;

        if (typeof mc.provideContext === 'function') {
            try {
                mc.provideContext({ tools: tools });
                return;
            } catch (e) { /* fall back to registering one by one */ }
        }
        tools.forEach(function (tool) {
            try { mc.registerTool(tool); } catch (e) { /* skip a tool the browser refuses */ }
        });
    });
})();
