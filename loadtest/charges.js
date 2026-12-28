// Criação de cobranças. SCENARIO:
//   plain      sem Idempotency-Key
//   idempotent uma Idempotency-Key nova a cada requisição
//   replay     repetição de chaves já usadas (devolve a resposta guardada)
import http from 'k6/http';
import { check, fail } from 'k6';
import exec from 'k6/execution';

const BASE_URL = __ENV.BASE_URL || 'http://laravel.test';
const SCENARIO = __ENV.SCENARIO || 'plain';
const BODY = JSON.stringify({ amount: 2500, currency: 'BRL', description: 'load test' });

if (!['plain', 'idempotent', 'replay'].includes(SCENARIO)) {
    throw new Error(`Unknown SCENARIO: ${SCENARIO}`);
}

export const options = {
    vus: Number(__ENV.VUS || 16),
    duration: __ENV.DURATION || '60s',
    summaryTrendStats: ['med', 'p(95)', 'p(99)', 'max'],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
    },
};

function createCharge(idempotencyKey, tags = {}) {
    const headers = {
        Authorization: `Bearer ${__ENV.API_KEY}`,
        'Content-Type': 'application/json',
        Accept: 'application/json',
    };

    if (idempotencyKey) {
        headers['Idempotency-Key'] = idempotencyKey;
    }

    return http.post(`${BASE_URL}/charges`, BODY, { headers, tags });
}

// Uma chave por VU para o cenário de replay, criada antes da medição.
export function setup() {
    const run = `${Date.now()}`;

    if (SCENARIO === 'replay') {
        for (let vu = 1; vu <= options.vus; vu++) {
            const response = createCharge(`${run}-replay-${vu}`, { phase: 'setup' });

            if (response.status !== 201) {
                fail(`setup failed with status ${response.status}`);
            }
        }
    }

    return { run };
}

export default function ({ run }) {
    const keys = {
        plain: null,
        idempotent: `${run}-${exec.vu.idInTest}-${exec.vu.iterationInInstance}`,
        replay: `${run}-replay-${exec.vu.idInTest}`,
    };
    const response = createCharge(keys[SCENARIO]);

    check(response, {
        'status is 201': (r) => r.status === 201,
        'replayed only in the replay scenario': (r) => (r.headers['Idempotent-Replayed'] === 'true') === (SCENARIO === 'replay'),
    });
}

export function handleSummary({ metrics }) {
    if (!metrics.iterations) {
        return { stdout: `RESULT ${SCENARIO} no requests measured\n` };
    }

    const duration = metrics.http_req_duration.values;
    const requests = metrics.iterations.values;
    const ms = (value) => value.toFixed(1);

    return {
        stdout: [
            `RESULT ${SCENARIO}`,
            `requests=${requests.count}`,
            `rps=${requests.rate.toFixed(1)}`,
            `p50=${ms(duration.med)}ms`,
            `p95=${ms(duration['p(95)'])}ms`,
            `p99=${ms(duration['p(99)'])}ms`,
            `max=${ms(duration.max)}ms`,
            `errors=${(metrics.http_req_failed.values.rate * 100).toFixed(2)}%`,
            `checks=${(metrics.checks.values.rate * 100).toFixed(2)}%`,
        ].join(' ') + '\n',
    };
}
