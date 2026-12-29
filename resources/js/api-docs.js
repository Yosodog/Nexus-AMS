const TOKEN_PLACEHOLDER = 'YOUR_TOKEN';
const IDEMPOTENCY_EXAMPLE = 'a-unique-value-per-attempt';

const indent = (text, spaces) => text
    .split('\n')
    .map((line, index) => (index === 0 ? line : `${' '.repeat(spaces)}${line}`))
    .join('\n');

const requestFor = (endpoint) => {
    const body = endpoint.dataset.body ? JSON.parse(endpoint.dataset.body) : null;

    return {
        method: endpoint.dataset.method,
        url: endpoint.dataset.url,
        body,
        idempotencyRequired: endpoint.dataset.idempotency === 'required',
    };
};

const samples = {
    curl: ({ method, url, body, idempotencyRequired }, token) => {
        const lines = [`curl${method === 'GET' ? '' : ` -X ${method}`} "${url}"`];

        lines.push(`  -H "Authorization: Bearer ${token}"`, '  -H "Accept: application/json"');

        if (idempotencyRequired) {
            lines.push(`  -H "Idempotency-Key: ${IDEMPOTENCY_EXAMPLE}"`);
        }

        if (body !== null) {
            lines.push('  -H "Content-Type: application/json"', `  -d '${JSON.stringify(body)}'`);
        }

        return lines.join(' \\\n');
    },
    javascript: ({ method, url, body, idempotencyRequired }, token) => {
        const headers = [`    Authorization: 'Bearer ${token}',`, "    Accept: 'application/json',"];

        if (idempotencyRequired) {
            headers.push("    'Idempotency-Key': crypto.randomUUID(),");
        }

        if (body !== null) {
            headers.push("    'Content-Type': 'application/json',");
        }

        const options = [`  method: '${method}',`, '  headers: {', ...headers, '  },'];

        if (body !== null) {
            options.push(`  body: JSON.stringify(${indent(JSON.stringify(body, null, 2), 2)}),`);
        }

        return [
            `const response = await fetch('${url}', {`,
            ...options,
            '});',
            '',
            'if (!response.ok) {',
            '  throw new Error((await response.json()).message);',
            '}',
            '',
            'const result = await response.json();',
        ].join('\n');
    },
    python: ({ method, url, body, idempotencyRequired }, token) => {
        const headers = [`    "Authorization": "Bearer ${token}",`, '    "Accept": "application/json",'];
        const lines = ['import requests'];

        if (idempotencyRequired) {
            lines.push('import uuid');
            headers.push('    "Idempotency-Key": str(uuid.uuid4()),');
        }

        lines.push('', `response = requests.${method.toLowerCase()}(`, `    "${url}",`, '    headers={', ...headers.map((header) => `    ${header}`), '    },');

        if (body !== null) {
            const pythonBody = JSON.stringify(body, null, 4)
                .replace(/\btrue\b/g, 'True')
                .replace(/\bfalse\b/g, 'False')
                .replace(/\bnull\b/g, 'None');

            lines.push(`    json=${indent(pythonBody, 4)},`);
        }

        lines.push('    timeout=30,', ')', 'response.raise_for_status()', 'result = response.json()');

        return lines.join('\n');
    },
};

const copyText = async (button, text) => {
    const original = button.textContent;

    try {
        await navigator.clipboard.writeText(text);
        button.textContent = 'Copied';
    } catch {
        button.textContent = 'Copy failed';
    }

    window.setTimeout(() => {
        button.textContent = original;
    }, 1500);
};

const initApiDocsRoot = (root) => {
    if (root.dataset.apiDocsReady === 'true') {
        return;
    }

    root.dataset.apiDocsReady = 'true';

    const tokenInput = root.querySelector('[data-api-token-input]');
    const searchInput = root.querySelector('[data-api-search]');
    const methodFilter = root.querySelector('[data-api-method-filter]');
    const resultCount = root.querySelector('[data-api-result-count]');
    const emptyState = root.querySelector('[data-api-empty]');
    const endpoints = [...root.querySelectorAll('[data-api-endpoint]')];
    const sections = [...root.querySelectorAll('[data-api-section]')];
    const token = () => tokenInput?.value.trim() || TOKEN_PLACEHOLDER;

    const renderSample = (group) => {
        const code = group.querySelector('[data-api-sample]');
        const endpoint = group.closest('[data-api-endpoint]');

        if (!code) {
            return;
        }

        if (!endpoint) {
            code.dataset.template ??= code.textContent;
            code.textContent = code.dataset.template.replaceAll(TOKEN_PLACEHOLDER, token());

            return;
        }

        const language = group.dataset.language ?? 'curl';

        code.textContent = samples[language](requestFor(endpoint), token());
    };

    const renderAllSamples = () => root.querySelectorAll('[data-api-sample-group]').forEach(renderSample);

    const applyFilters = () => {
        const terms = (searchInput?.value ?? '').toLowerCase().split(/\s+/).filter(Boolean);
        const method = methodFilter?.value ?? '';
        let visible = 0;

        endpoints.forEach((endpoint) => {
            const matchesText = terms.every((term) => endpoint.dataset.search.includes(term));
            const matchesMethod = method === ''
                || (method === 'WRITE' ? endpoint.dataset.method !== 'GET' : endpoint.dataset.method === method);
            const show = matchesText && matchesMethod;

            endpoint.hidden = !show;
            visible += show ? 1 : 0;
        });

        sections.forEach((section) => {
            section.hidden = section.querySelectorAll('[data-api-endpoint]:not([hidden])').length === 0;
        });

        if (resultCount) {
            resultCount.textContent = String(visible);
        }

        emptyState?.classList.toggle('hidden', visible !== 0);
    };

    const openLinkedEndpoint = () => {
        const id = window.location.hash.slice(1);
        const target = id ? document.getElementById(id) : null;

        if (target instanceof HTMLDetailsElement && root.contains(target)) {
            target.open = true;
        }
    };

    tokenInput?.addEventListener('input', renderAllSamples);
    searchInput?.addEventListener('input', applyFilters);
    methodFilter?.addEventListener('change', applyFilters);
    window.addEventListener('hashchange', openLinkedEndpoint);

    root.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target.closest('button') : null;

        if (!target) {
            return;
        }

        if (target.dataset.apiCopy !== undefined) {
            await copyText(target, target.dataset.apiCopy);

            return;
        }

        const group = target.closest('[data-api-sample-group]');

        if (group && target.dataset.apiLanguage) {
            group.dataset.language = target.dataset.apiLanguage;
            group.querySelectorAll('[data-api-language]').forEach((button) => {
                button.classList.toggle('btn-active', button === target);
                button.setAttribute('aria-pressed', String(button === target));
            });
            renderSample(group);

            return;
        }

        if (group && target.dataset.apiCopySample !== undefined) {
            await copyText(target, group.querySelector('[data-api-sample]')?.textContent ?? '');

            return;
        }

        const tryPanel = target.closest('[data-api-try]');

        if (tryPanel && target.dataset.apiTryRun !== undefined) {
            const output = tryPanel.querySelector('[data-api-try-output]');
            const url = tryPanel.querySelector('[data-api-try-url]')?.value.trim() ?? '';

            output.classList.remove('hidden');

            if (!url.startsWith(`${window.location.origin}/api/v1/`) || /[{}]/.test(url)) {
                output.textContent = 'Replace the parts in {braces} with real values first. The URL must stay on this site\'s /api/v1 path.';

                return;
            }

            target.disabled = true;
            output.textContent = 'Loading…';

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const text = await response.text();
                let formatted = text;

                try {
                    formatted = JSON.stringify(JSON.parse(text), null, 2);
                } catch {
                    // Not JSON: show the body as it came back.
                }

                output.textContent = `HTTP ${response.status}\n\n${formatted}`;
            } catch (error) {
                output.textContent = `The request could not be sent: ${error.message}`;
            } finally {
                target.disabled = false;
            }
        }
    });

    openLinkedEndpoint();
};

export const initApiDocs = (root = document) => {
    root.querySelectorAll('[data-api-docs]').forEach(initApiDocsRoot);
};
