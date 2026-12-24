// The gate after a deploy: health, release and closed doors, no write. Run by templates/gate.yaml.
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

// Without a token the service must refuse, so the gate reads no data. A token for the gate would
// need an account of its own (docs/platform.md, "Who may call the service").
function refusesAStranger(name, response) {
  check(response, { [`${name} needs a token`]: r => r.status === 401 });
}

export default function gate() {
  check(http.get(`${url}/api/health`), { 'the service is healthy': r => r.status === 204 });

  const refused = { responseCallback: http.expectedStatuses(401) };
  for (const path of ['/api/customers', '/api/customer_types', '/api/customer_statuses']) {
    refusesAStranger(path, http.get(`${url}${path}`, refused));
  }

  const query = JSON.stringify({ query: '{ customers(first: 1) { edges { node { id } } } }' });
  const answer = http.post(`${url}/api/graphql`, query, {
    headers: { 'Content-Type': 'application/json' },
    ...refused,
  });
  refusesAStranger('GraphQL', answer);

  const metrics = http.get(`${url}/metrics/app`, { responseCallback: http.expectedStatuses(404) });
  check(metrics, { 'the API port serves no metrics': r => r.status === 404 });
}
