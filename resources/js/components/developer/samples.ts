/** Code samples (cURL, PHP, Node, Python) for the API docs and the playground. */
export function samples(lang: string, base: string, method: string, path: string, body: Record<string, unknown> | null, key = 'msk_your_key_here'): string {
    const url = base + path.replace('{number}', '1').replace('{contact}', '42').replace('{message}', '1001').replace('{campaign}', '7').replace('{flow}', '3').replace('{group}', '5').replace('{tag}', 'vip');
    const json = body ? JSON.stringify(body, null, 2) : null;

    switch (lang) {
        case 'php':
            return `<?php\n$ch = curl_init('${url}');\ncurl_setopt_array($ch, [\n    CURLOPT_CUSTOMREQUEST => '${method}',\n    CURLOPT_RETURNTRANSFER => true,\n    CURLOPT_HTTPHEADER => [\n        'Authorization: Bearer ${key}',\n        'Content-Type: application/json',\n        'Idempotency-Key: ' . bin2hex(random_bytes(8)),\n    ],${json ? `\n    CURLOPT_POSTFIELDS => json_encode(${json.replace(/"([^"]+)":/g, "'$1' =>").replace(/\{/g, '[').replace(/\}/g, ']')}),` : ''}\n]);\n$response = json_decode(curl_exec($ch), true);`;
        case 'node':
            return `const res = await fetch('${url}', {\n  method: '${method}',\n  headers: {\n    Authorization: 'Bearer ${key}',\n    'Content-Type': 'application/json',\n    'Idempotency-Key': crypto.randomUUID(),\n  },${json ? `\n  body: JSON.stringify(${json}),` : ''}\n});\nconst data = await res.json();`;
        case 'python':
            return `import requests, uuid\n\nres = requests.${method.toLowerCase()}(\n    "${url}",\n    headers={"Authorization": "Bearer ${key}", "Idempotency-Key": str(uuid.uuid4())},${json ? `\n    json=${json.replace(/true/g, 'True').replace(/false/g, 'False').replace(/null/g, 'None')},` : ''}\n)\nprint(res.json())`;
        default:
            return `curl -X ${method} '${url}' \\\n  -H 'Authorization: Bearer ${key}' \\\n  -H 'Content-Type: application/json'${json ? ` \\\n  -d '${json.replace(/\n\s*/g, ' ')}'` : ''}`;
    }
}

export const EXAMPLES: Record<string, Record<string, unknown>> = {
    'POST /messages': { number_id: 1, to: '+919876543210', type: 'text', text: 'Hi {{first_name|there}}, your order is ready!' },
    'POST /messages/bulk': { number_ids: [1], to: ['+919876543210', '+919812345678'], template_id: 12, min_delay: 10, max_delay: 30 },
    'POST /contacts': { phone: '+919876543210', name: 'Asha Rao', tags: ['vip'], custom_fields: { city: 'Pune' } },
    'PATCH /contacts/{contact}': { name: 'Asha R.', tags: ['vip', 'wholesale'] },
    'POST /contacts/{contact}/tags': { tags: ['diwali'] },
    'POST /groups/{group}/messages': { text: '{Good morning|Hello} everyone!' },
    'POST /campaigns': { name: 'Diwali offer', number_ids: [1, 2], template_id: 12, segment_id: 4 },
    'POST /flows/{flow}/trigger': { phone: '+919876543210', vars: { order: 'A123' } },
};

