import ScenarioUtils from '../../utils/scenarioUtils.js';
import Utils from '../../utils/utils.js';

const scenarioName = 'createCustomerStatus';

const utils = new Utils();
const scenarioUtils = new ScenarioUtils(utils, scenarioName);

export const options = scenarioUtils.getOptions();

export default function createCustomerStatus() {
  const statusData = generateCustomerStatusData();

  const response = utils.createCustomerStatus(statusData);

  utils.checkResponse(response, 'is status 201', res => res.status === 201);
}

function generateCustomerStatusData() {
  const statusNames = ['Active', 'Inactive', 'Lead', 'Prospect', 'Converted', 'Churned', 'Pending'];

  return {
    value: utils.generateUniqueValue(statusNames[Math.floor(Math.random() * statusNames.length)]),
  };
}
