import http from 'k6/http';
import { loadSharedJsonFile } from './sharedDataLoader.js';

export default class InsertCustomersUtils {
  constructor(utils, scenarioName) {
    this.utils = utils;
    this.config = utils.getConfig();
    this.scenarioName = scenarioName;
    this.additionalCustomersRatio = 1.1;
    this.smokeConfig = this.config.endpoints[scenarioName].smoke;
    this.averageConfig = this.config.endpoints[scenarioName].average;
    this.stressConfig = this.config.endpoints[scenarioName].stress;
    this.spikeConfig = this.config.endpoints[scenarioName].spike;
  }

  loadInsertedCustomers() {
    return loadSharedJsonFile(
      this.config.customersFileLocation,
      this.config.customersFileName,
      'inserted customers'
    );
  }

  *customersGenerator(numberOfCustomers, types, statuses) {
    for (let i = 0; i < numberOfCustomers; i++) {
      const customer = this.utils.generateCustomer(types, statuses);

      yield customer;
    }
  }

  prepareCustomerBatch(batchSize, types, statuses) {
    const generator = this.customersGenerator(batchSize, types, statuses);
    const batch = [];

    for (let requestIndex = 0; requestIndex < batchSize; requestIndex++) {
      const customer = generator.next().value;
      batch.push(customer);
    }

    return batch;
  }

  *requestGenerator(numberOfCustomers, types, statuses) {
    for (let i = 0; i < numberOfCustomers; i++) {
      const customerData = this.utils.generateCustomer(types, statuses);
      const payload = JSON.stringify(customerData);

      const request = {
        method: 'POST',
        url: this.utils.getBaseHttpUrl(),
        body: payload,
        params: this.utils.getJsonHeader(),
      };

      yield request;
    }
  }

  prepareRequestBatch(numberOfCustomers, batchSize, types, statuses) {
    const generator = this.requestGenerator(numberOfCustomers, types, statuses);
    const requestBatch = [];

    for (let i = 0; i < numberOfCustomers; i++) {
      const { value, done } = generator.next();
      if (done) break;
      requestBatch.push(value);
    }

    return requestBatch;
  }

  insertCustomers(numberOfCustomers, types, statuses) {
    const batchSize = Math.min(this.config.batchSize, numberOfCustomers);
    const customers = [];

    // Process customers in batches to avoid overwhelming the API
    for (let offset = 0; offset < numberOfCustomers; offset += batchSize) {
      const currentBatchSize = Math.min(batchSize, numberOfCustomers - offset);
      const requestBatch = this.prepareRequestBatch(currentBatchSize, batchSize, types, statuses);

      const responses = http.batch(requestBatch);

      responses.forEach(response => {
        if (response.status === 201) {
          try {
            const customer = JSON.parse(response.body);
            // Extract ID from @id IRI (e.g., /api/customers/01K85E6755EFKTKPFMK6WHF99V)
            if (customer['@id']) {
              customer.id = customer['@id'].split('/').pop();
            }
            customers.push(customer);
          } catch (error) {
            console.error(`Failed to parse customer response: ${error.message}`);
          }
        } else {
          console.error(
            `Failed to create customer. Status: ${response.status}, Body: ${response.body}`
          );
        }
      });

      // Log progress
      console.log(`Created ${customers.length}/${numberOfCustomers} customers`);
    }

    if (customers.length === 0) {
      throw new Error(
        'Failed to create any customers. Check API endpoint and ensure the service is running.'
      );
    }

    return customers;
  }

  parseCollectionResponse(response, resourceName) {
    if (response.status !== 200) {
      console.warn(
        `Unable to fetch existing ${resourceName}. Status: ${response.status}. Falling back to seed creation.`
      );
      return [];
    }

    const bodyText = `${response.body ?? ''}`.trim();

    if (bodyText === '') {
      console.warn(
        `Received an empty ${resourceName} collection response. Falling back to seed creation.`
      );
      return [];
    }

    try {
      const body = JSON.parse(bodyText);
      if (Array.isArray(body['hydra:member'])) {
        return body['hydra:member'];
      }

      if (Array.isArray(body.member)) {
        return body.member;
      }

      if (Array.isArray(body)) {
        return body;
      }

      return [];
    } catch (error) {
      console.warn(
        `Failed to parse ${resourceName} collection response: ${error.message}. Falling back to seed creation.`
      );
      return [];
    }
  }

  insertCustomerTypes() {
    // Try to fetch existing types first
    const getResponse = this.utils.getCustomerTypes();

    const existingTypes = this.parseCollectionResponse(getResponse, 'customer types');
    if (existingTypes.length > 0) {
      return existingTypes;
    }

    // If no existing types, create them
    const types = [
      { value: this.utils.generateUniqueValue('Premium') },
      { value: this.utils.generateUniqueValue('Standard') },
      { value: this.utils.generateUniqueValue('Enterprise') },
      { value: this.utils.generateUniqueValue('Basic') },
      { value: this.utils.generateUniqueValue('VIP') },
    ];

    const createdTypes = [];
    for (const typeData of types) {
      const response = this.utils.createCustomerType(typeData);
      if (response.status === 201) {
        try {
          createdTypes.push(JSON.parse(response.body));
        } catch (error) {
          throw new Error(
            `Failed to parse created customer type response. Status: ${response.status}, Body: ${response.body}, Error: ${error.message}`
          );
        }
      }
    }

    return createdTypes;
  }

  insertCustomerStatuses() {
    // Try to fetch existing statuses first
    const getResponse = this.utils.getCustomerStatuses();

    const existingStatuses = this.parseCollectionResponse(getResponse, 'customer statuses');
    if (existingStatuses.length > 0) {
      return existingStatuses;
    }

    // If no existing statuses, create them
    const statuses = [
      { value: this.utils.generateUniqueValue('Active') },
      { value: this.utils.generateUniqueValue('Inactive') },
      { value: this.utils.generateUniqueValue('Pending') },
      { value: this.utils.generateUniqueValue('Suspended') },
      { value: this.utils.generateUniqueValue('Archived') },
    ];

    const createdStatuses = [];
    for (const statusData of statuses) {
      const response = this.utils.createCustomerStatus(statusData);
      if (response.status === 201) {
        try {
          createdStatuses.push(JSON.parse(response.body));
        } catch (error) {
          throw new Error(
            `Failed to parse created customer status response. Status: ${response.status}, Body: ${response.body}, Error: ${error.message}`
          );
        }
      }
    }

    return createdStatuses;
  }

  countRequestForRampingRate(startRps, targetRps, duration) {
    const acceleration = (targetRps - startRps) / duration;

    return Math.round(startRps * duration + (acceleration * duration * duration) / 2);
  }

  prepareCustomers() {
    const types = this.insertCustomerTypes();
    const statuses = this.insertCustomerStatuses();
    return this.insertCustomers(this.countTotalRequest(), types, statuses);
  }

  countTotalRequest() {
    if (this.utils.isCLIVariableTrue('run_benchmark')) {
      return this.countBenchmarkRequest();
    }

    const requestsMap = {
      run_smoke: this.countSmokeRequest.bind(this),
      run_average: this.countAverageRequest.bind(this),
      run_stress: this.countStressRequest.bind(this),
      run_spike: this.countSpikeRequest.bind(this),
    };

    let totalRequests = 0;

    for (const key in requestsMap) {
      if (this.utils.getCLIVariable(key) !== 'false') {
        totalRequests += requestsMap[key]();
      }
    }

    return Math.round(totalRequests * this.additionalCustomersRatio);
  }

  countBenchmarkRequest() {
    const fixturePoolSize = this.utils.getIntCLIVariable('benchmark_fixture_pool_size', 100);
    const expectedRequests = this.utils.getIntCLIVariable(
      'benchmark_expected_requests',
      fixturePoolSize
    );
    const deleteMinFixturePool = this.utils.getIntCLIVariable(
      'benchmark_delete_min_fixture_pool',
      fixturePoolSize
    );

    return this.scenarioName.toLowerCase().includes('delete')
      ? Math.max(expectedRequests, fixturePoolSize, deleteMinFixturePool)
      : fixturePoolSize;
  }

  countSmokeRequest() {
    return this.smokeConfig.rps * this.smokeConfig.duration;
  }

  countAverageRequest() {
    return this.countDefaultRequests(this.averageConfig);
  }

  countStressRequest() {
    return this.countDefaultRequests(this.stressConfig);
  }

  countDefaultRequests(config) {
    const riseRequests = this.countRequestForRampingRate(0, config.rps, config.duration.rise);

    const plateauRequests = config.rps * config.duration.plateau;

    const fallRequests = this.countRequestForRampingRate(config.rps, 0, config.duration.fall);

    return riseRequests + plateauRequests + fallRequests;
  }

  countSpikeRequest() {
    const spikeRiseRequests = this.countRequestForRampingRate(
      0,
      this.spikeConfig.rps,
      this.spikeConfig.duration.rise
    );

    const spikeFallRequests = this.countRequestForRampingRate(
      this.spikeConfig.rps,
      0,
      this.spikeConfig.duration.fall
    );

    return spikeRiseRequests + spikeFallRequests;
  }
}
