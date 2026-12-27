workspace {

    !identifiers hierarchical

    model {
        properties {
            "structurizr.groupSeparator" "/"
        }

        softwareSystem = softwareSystem "VilnaCRM" {
            coreService = container "Core Service" {

                group "Application" {
                    createCustomerProcessor = component "CreateCustomerProcessor" "Processes HTTP requests for customer creation" "RequestProcessor" {
                        tags "Item"
                    }
                    customerPatchProcessor = component "CustomerPatchProcessor" "Processes HTTP requests for customer updates" "RequestProcessor" {
                        tags "Item"
                    }
                    customerPutProcessor = component "CustomerPutProcessor" "Processes HTTP requests for customer replacement" "RequestProcessor" {
                        tags "Item"
                    }
                    createStatusProcessor = component "CreateStatusProcessor" "Processes HTTP requests for status creation" "RequestProcessor" {
                        tags "Item"
                    }
                    customerReferenceDeleteProcessor = component "CustomerReferenceDeleteProcessor" "Deletes a type or status and refuses while customers use it" "RequestProcessor" {
                        tags "Item"
                    }
                    customerEmailConflictProcessor = component "CustomerEmailConflictProcessor" "Reports a lost race for an email address as a validation error" "RequestProcessor" {
                        tags "Item"
                    }
                    customerReferenceValueConflictProcessor = component "CustomerReferenceValueConflictProcessor" "Reports a type or status value that is taken as a validation error" "RequestProcessor" {
                        tags "Item"
                    }
                    createTypeProcessor = component "CreateTypeProcessor" "Processes HTTP requests for type creation" "RequestProcessor" {
                        tags "Item"
                    }
                    createCustomerCommandHandler = component "CreateCustomerCommandHandler" "Handles CreateCustomerCommand" "CommandHandler" {
                        tags "Item"
                    }
                    updateCustomerCommandHandler = component "UpdateCustomerCommandHandler" "Handles UpdateCustomerCommand" "CommandHandler" {
                        tags "Item"
                    }
                    createStatusCommandHandler = component "CreateStatusCommandHandler" "Handles CreateStatusCommand" "CommandHandler" {
                        tags "Item"
                    }
                    createTypeCommandHandler = component "CreateTypeCommandHandler" "Handles CreateTypeCommand" "CommandHandler" {
                        tags "Item"
                    }
                    healthCheckController = component "HealthCheckController" "Handles health check requests" "Controller" {
                        tags "Item"
                    }
                    dbCheckSubscriber = component "DBCheckSubscriber" "Checks database health" "EventSubscriber" {
                        tags "Item"
                    }
                    cacheCheckSubscriber = component "CacheCheckSubscriber" "Checks cache health" "EventSubscriber" {
                        tags "Item"
                    }
                    brokerCheckSubscriber = component "BrokerCheckSubscriber" "Checks message broker health" "EventSubscriber" {
                        tags "Item"
                    }
                    customerCreatedMetricsSubscriber = component "CustomerCreatedMetricsSubscriber" "Emits metrics when customer created" "EventSubscriber" {
                        tags "Item"
                    }
                    customerUpdatedMetricsSubscriber = component "CustomerUpdatedMetricsSubscriber" "Emits metrics when customer updated" "EventSubscriber" {
                        tags "Item"
                    }
                    customerDeletedMetricsSubscriber = component "CustomerDeletedMetricsSubscriber" "Emits metrics when customer deleted" "EventSubscriber" {
                        tags "Item"
                    }
                    customerCacheInvalidationSubscribers = component "CustomerCacheInvalidationSubscribers" "Translate customer domain events into cache invalidation and refresh requests" "EventSubscriber" {
                        tags "Item"
                    }
                    cacheInvalidationCommandHandler = component "CacheInvalidationCommandHandler" "Invalidates resolved cache tags and schedules asynchronous refresh commands" "CommandHandler" {
                        tags "Item"
                    }
                    cacheRefreshCommandHandler = component "CacheRefreshCommandHandler" "Consumes shared cache refresh commands and routes them to context handlers" "CommandHandler" {
                        tags "Item"
                    }
                    customerCacheRefreshCommandHandler = component "CustomerCacheRefreshCommandHandler" "Warms customer cache entries for refresh targets" "CommandHandler" {
                        tags "Item"
                    }
                    businessMetricsEmitterInterface = component "BusinessMetricsEmitterInterface" "Interface for emitting business metrics" "Interface" {
                        tags "Item"
                    }
                }

                group "Domain" {
                    customer = component "Customer" "Represents a customer aggregate" "Entity" {
                        tags "Item"
                    }
                    customerStatus = component "CustomerStatus" "Represents customer status" "Entity" {
                        tags "Item"
                    }
                    customerType = component "CustomerType" "Represents customer type" "Entity" {
                        tags "Item"
                    }
                    healthCheckEvent = component "HealthCheckEvent" "Represents a health check event" "DomainEvent" {
                        tags "Item"
                    }
                    customerCreatedEvent = component "CustomerCreatedEvent" "Emitted when a customer is created" "DomainEvent" {
                        tags "Item"
                    }
                    customerUpdatedEvent = component "CustomerUpdatedEvent" "Emitted when a customer is updated" "DomainEvent" {
                        tags "Item"
                    }
                    customerDeletedEvent = component "CustomerDeletedEvent" "Emitted when a customer is deleted" "DomainEvent" {
                        tags "Item"
                    }
                }

                group "Infrastructure" {
                    ormCustomerRepository = component "OrmCustomerRepository" "Manages access to customers" "Repository" {
                        tags "Item"
                    }
                    ormStatusRepository = component "OrmStatusRepository" "Manages access to statuses" "Repository" {
                        tags "Item"
                    }
                    ormTypeRepository = component "OrmTypeRepository" "Manages access to types" "Repository" {
                        tags "Item"
                    }
                    tenantFilter = component "TenantFilter" "Adds the tenant condition to every query on a tenant table" "Filter" {
                        tags "Item"
                    }
                    tenantFilterActivator = component "TenantFilterActivator" "Points the tenant filter at the tenant of the request or message" "Filter" {
                        tags "Item"
                    }
                    tenantQueryExtension = component "TenantQueryExtension" "Points the tenant filter at the current tenant before each API Platform read" "Extension" {
                        tags "Item"
                    }
                    tenantIdResolver = component "ScopedTenantIdResolver" "Resolves the tenant of the request or message" "Resolver" {
                        tags "Item"
                    }
                    tenantRequestListener = component "TenantRequestListener" "Rejects a business request without a tenant" "EventListener" {
                        tags "Item"
                    }
                    cacheConnectionListener = component "CacheConnectionListener" "Replaces a broken connection to the cache" "EventListener" {
                        tags "Item"
                    }
                    tenantMiddleware = component "TenantMiddleware" "Carries the tenant with every message" "Middleware" {
                        tags "Item"
                    }
                    cachedCustomerRepository = component "CachedCustomerRepository" "Reads customers through Redis-backed cache policies with repository fallback" "Repository" {
                        tags "Item"
                    }
                    cacheInvalidationDoctrineEventListener = component "CacheInvalidationDoctrineEventListener" "Observes Doctrine ORM flush changes and schedules cache invalidation" "EventListener" {
                        tags "Item"
                    }
                    cacheInvalidationTagResolver = component "CacheInvalidationTagResolver" "Resolves entity changes into cache tags for the active context" "Resolver" {
                        tags "Item"
                    }
                    cacheRefreshPolicyResolver = component "CacheRefreshPolicyResolver" "Resolves cache refresh policies by context and cache family" "Resolver" {
                        tags "Item"
                    }
                    cacheRefreshCommandHandlerResolver = component "CacheRefreshCommandHandlerResolver" "Routes refresh commands to context-specific cache warmers" "Resolver" {
                        tags "Item"
                    }
                    eventBus = component "InMemorySymfonyEventBus" "Handles event publishing" "EventBus" {
                        tags "Item"
                    }
                    prometheusMetricsEmitter = component "PrometheusBusinessMetricsEmitter" "Counts business metrics in the memory of the pod" "Emitter" {
                        tags "Item"
                    }
                    apiEndpointMetricsSubscriber = component "ApiEndpointBusinessMetricsSubscriber" "Emits metrics for API endpoint invocations" "EventSubscriber" {
                        tags "Item"
                    }
                    metricsController = component "MetricsController" "Serves /metrics/app on the management port" "Controller" {
                        tags "Item"
                    }
                    messageWorker = component "Message worker" "Handles messages and the periodic tasks in a process of its own" "messenger:consume" {
                        tags "Item"
                    }
                    reconcileCustomerCacheCommand = component "ReconcileCustomerCacheCommand" "Removes the cache entries of customers that changed recently" "Command" {
                        tags "Item"
                    }
                    customerAuditListener = component "CustomerAuditListener" "Logs who changed which customer, type or status" "EventListener" {
                        tags "Item"
                    }
                    prometheusStorage = component "ApcuPrometheusStorage" "Keeps the series that all workers of the pod share" "Storage" {
                        tags "Item"
                    }
                    kernelTerminateEvent = component "KernelTerminateEvent" "Symfony kernel event fired after response is sent" "FrameworkEvent" {
                        tags "Item"
                    }
                }

                database = component "Database" "Stores application data" "PostgreSQL 19" {
                    tags "Database"
                }
                cache = component "Cache" "Caches application data" "Valkey" {
                    tags "Database"
                }
                messageBroker = component "Message Broker" "Handles asynchronous messaging" "Kafka" {
                    tags "Database"
                }
                prometheus = component "Prometheus" "Scrapes the metrics and judges a canary" "Prometheus-compatible store" {
                    tags "ExternalService"
                }

                createCustomerProcessor -> createCustomerCommandHandler "dispatches CreateCustomerCommand"
                customerPatchProcessor -> updateCustomerCommandHandler "dispatches UpdateCustomerCommand"
                customerPutProcessor -> updateCustomerCommandHandler "dispatches UpdateCustomerCommand"
                createCustomerCommandHandler -> customer "creates"
                updateCustomerCommandHandler -> customer "updates"
                createCustomerCommandHandler -> ormCustomerRepository "persists via"
                updateCustomerCommandHandler -> ormCustomerRepository "uses"
                ormCustomerRepository -> customer "save and load"
                ormCustomerRepository -> database "accesses data"

                createStatusProcessor -> createStatusCommandHandler "dispatches CreateStatusCommand"
                createStatusCommandHandler -> customerStatus "creates"
                createStatusCommandHandler -> ormStatusRepository "persists via"
                ormStatusRepository -> customerStatus "save and load"
                ormStatusRepository -> database "accesses data"

                createTypeProcessor -> createTypeCommandHandler "dispatches CreateTypeCommand"
                createTypeCommandHandler -> customerType "creates"
                createTypeCommandHandler -> ormTypeRepository "persists via"
                ormTypeRepository -> customerType "save and load"
                ormTypeRepository -> database "accesses data"

                customerReferenceDeleteProcessor -> ormTypeRepository "deletes via"
                customerReferenceDeleteProcessor -> ormStatusRepository "deletes via"
                customerEmailConflictProcessor -> createCustomerProcessor "wraps"
                customerEmailConflictProcessor -> customerPatchProcessor "wraps"
                customerEmailConflictProcessor -> customerPutProcessor "wraps"
                customerReferenceValueConflictProcessor -> createTypeProcessor "wraps"
                customerReferenceValueConflictProcessor -> createStatusProcessor "wraps"

                tenantFilterActivator -> tenantIdResolver "asks for the tenant"
                tenantQueryExtension -> tenantFilterActivator "activates"
                tenantRequestListener -> tenantFilterActivator "activates"
                cacheConnectionListener -> cache "connects again to"
                tenantMiddleware -> tenantFilterActivator "activates"
                tenantMiddleware -> messageBroker "stamps messages for"
                tenantFilterActivator -> tenantFilter "sets the tenant of"
                tenantMiddleware -> tenantIdResolver "sets the tenant of the message in"
                ormCustomerRepository -> tenantFilter "queries through"
                ormCustomerRepository -> tenantIdResolver "builds keys with the tenant of"

                healthCheckController -> healthCheckEvent "creates"
                healthCheckEvent -> dbCheckSubscriber "triggers"
                healthCheckEvent -> cacheCheckSubscriber "triggers"
                healthCheckEvent -> brokerCheckSubscriber "triggers"
                dbCheckSubscriber -> database "checks"
                cacheCheckSubscriber -> cache "checks"
                brokerCheckSubscriber -> messageBroker "checks"

                healthCheckController -> eventBus "publishes via"
                eventBus -> healthCheckEvent "dispatches"

                createCustomerCommandHandler -> customerCreatedEvent "publishes"
                updateCustomerCommandHandler -> customerUpdatedEvent "publishes"
                updateCustomerCommandHandler -> customerDeletedEvent "publishes on delete"
                customerCreatedEvent -> customerCreatedMetricsSubscriber "triggers"
                customerUpdatedEvent -> customerUpdatedMetricsSubscriber "triggers"
                customerDeletedEvent -> customerDeletedMetricsSubscriber "triggers"
                customerCreatedEvent -> customerCacheInvalidationSubscribers "triggers"
                customerUpdatedEvent -> customerCacheInvalidationSubscribers "triggers"
                customerDeletedEvent -> customerCacheInvalidationSubscribers "triggers"

                kernelTerminateEvent -> apiEndpointMetricsSubscriber "triggers"

                customerCreatedMetricsSubscriber -> businessMetricsEmitterInterface "emits via"
                customerUpdatedMetricsSubscriber -> businessMetricsEmitterInterface "emits via"
                customerDeletedMetricsSubscriber -> businessMetricsEmitterInterface "emits via"
                customerCacheInvalidationSubscribers -> cacheInvalidationCommandHandler "dispatch invalidation"
                ormCustomerRepository -> cacheInvalidationDoctrineEventListener "flush changes observed by"
                cacheInvalidationDoctrineEventListener -> cacheInvalidationTagResolver "resolves tags through"
                cacheInvalidationDoctrineEventListener -> cacheInvalidationCommandHandler "dispatches after flush"
                cacheInvalidationCommandHandler -> cache "invalidates tags"
                cacheInvalidationCommandHandler -> messageBroker "enqueues CacheRefreshCommand"
                messageBroker -> messageWorker "delivers events and cache refresh work"
                messageWorker -> cacheRefreshCommandHandler "runs"
                messageWorker -> reconcileCustomerCacheCommand "runs every 5 minutes"
                reconcileCustomerCacheCommand -> ormCustomerRepository "reads recent changes from"
                reconcileCustomerCacheCommand -> cacheInvalidationCommandHandler "invalidates through"
                ormCustomerRepository -> customerAuditListener "flush changes observed by"
                cacheRefreshCommandHandler -> cacheRefreshCommandHandlerResolver "routes through"
                cacheRefreshCommandHandlerResolver -> customerCacheRefreshCommandHandler "selects customer warmer"
                customerCacheRefreshCommandHandler -> ormCustomerRepository "loads source data"
                customerCacheRefreshCommandHandler -> cache "warms entries"
                cachedCustomerRepository -> cacheRefreshPolicyResolver "resolves cache policies"
                cachedCustomerRepository -> cache "reads and stores entries"
                cachedCustomerRepository -> ormCustomerRepository "falls back on misses"
                businessMetricsEmitterInterface -> prometheusMetricsEmitter "implemented by"
                prometheusMetricsEmitter -> prometheusStorage "adds to"
                metricsController -> prometheusStorage "reads"
                prometheus -> metricsController "scrapes on the management port"
                apiEndpointMetricsSubscriber -> businessMetricsEmitterInterface "emits via"
            }
        }
    }

    views {
        component softwareSystem.coreService "Components_All" {
            include *
        }

        styles {
            element "Item" {
                color white
                background #34abeb
            }
            element "Database" {
                color white
                shape cylinder
                background #34abeb
            }
            element "ExternalService" {
                color white
                shape component
                background #f5a623
            }
        }
    }
}
