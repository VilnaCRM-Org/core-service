import http from 'k6/http';
import ScenarioUtils from '../../utils/scenarioUtils.js';
import Utils from '../../utils/utils.js';
import counter from 'k6/x/counter';

const scenarioName = 'graphQLGetCustomerStatus';

const utils = new Utils();
const scenarioUtils = new ScenarioUtils(utils, scenarioName);

export const options = scenarioUtils.getOptions();

export function setup() {
  // Fetch existing customer statuses created by prepareCustomers script
  const response = http.get(
    `${utils.getBaseUrl()}/customer_statuses?itemsPerPage=30`,
    utils.getAuthorizedHeader()
  );

  if (response.status !== 200) {
    throw new Error('Failed to fetch customer statuses for GraphQL get customer status load test.');
  }

  const data = JSON.parse(response.body);
  const statuses = data.member || [];

  if (statuses.length === 0) {
    throw new Error('No customer statuses found. Please run prepareCustomers script first.');
  }

  return {
    statuses: statuses,
    totalStatuses: statuses.length,
  };
}

export default function getCustomerStatus(data) {
  // Use counter to select different status for each iteration
  const status = data.statuses[counter.up() % data.totalStatuses];

  const query = `
    query {
      customerStatus(id: "${status['@id']}") {
        id
        value
        ulid
      }
    }`;

  const response = http.post(
    utils.getBaseGraphQLUrl(),
    JSON.stringify({ query: query }),
    utils.getGraphQLHeader()
  );

  utils.checkResponse(response, 'customerStatus query returned', res => {
    const body = JSON.parse(res.body);
    if (body.errors) {
      console.error('GraphQL errors:', JSON.stringify(body.errors));
      return false;
    }
    if (!body.data || !body.data.customerStatus) {
      console.error('Missing data in response:', JSON.stringify(body));
      return false;
    }
    return body.data.customerStatus.id !== undefined;
  });
}

export function teardown(data) {
  // Statuses will be cleaned up by CleanupCustomers script
  console.log(`Tested ${data.totalStatuses} customer statuses via GraphQL get single status`);
}
