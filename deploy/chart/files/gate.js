// The gate after a deploy: GET requests and one GraphQL query, no write. Run by templates/gate.yaml.
import http from 'k6/http';
import { check } from 'k6';

const url = __ENV.BASE_URL;

export const options = {
  vus: 2,
  iterations: 40,
  summaryTrendStats: ['avg', 'p(95)', 'max'],
  thresholds: {
    checks: ['rate==1'],
    http_req_failed: ['rate==0'],
    http_req_duration: [`p(95)<${__ENV.MAX_P95_MS}`],
  },
};

// The answers must come from the release that was just deployed.
export function setup() {
  const digest = http.get(`${url}/ping`).headers['X-Build-Digest'];
  if (digest !== __ENV.EXPECTED_DIGEST) {
    throw new Error(`the service runs ${digest}, expected ${__ENV.EXPECTED_DIGEST}`);
  }
}

function collection(path) {
  const response = http.get(`${url}${path}`, { headers: { Accept: 'application/ld+json' } });
  check(response, {
    [`${path} answers 200`]: r => r.status === 200,
    [`${path} is a collection`]: r => Array.isArray(r.json('member')),
  });
}

export default function gate() {
  check(http.get(`${url}/api/health`), { 'the service is healthy': r => r.status === 204 });

  collection('/api/customers?itemsPerPage=1');
  collection('/api/customer_types?itemsPerPage=1');
  collection('/api/customer_statuses?itemsPerPage=1');

  const query = JSON.stringify({ query: '{ customers(first: 1) { edges { node { id } } } }' });
  const answer = http.post(`${url}/api/graphql`, query, {
    headers: { 'Content-Type': 'application/json' },
  });
  check(answer, {
    'GraphQL answers without an error': r => r.status === 200 && r.json('errors') === undefined,
  });

  const metrics = http.get(`${url}/metrics/app`, { responseCallback: http.expectedStatuses(404) });
  check(metrics, { 'the API port serves no metrics': r => r.status === 404 });
}
