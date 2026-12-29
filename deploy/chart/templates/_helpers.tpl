{{/* Labels of an object that this chart adds to those of the library. */}}
{{- define "core-service.labels" -}}
{{- include "vilna-service.labels" (dict "root" . "v" (index .Values "vilna-service")) -}}
{{- end -}}

{{/* The labels of the owner, for pods that must not have the labels of the service. */}}
{{- define "core-service.ownerLabels" -}}
{{- toYaml (index .Values "vilna-service" "commonLabels") -}}
{{- end -}}

{{/*
The Rollout of the library with what the library has no value for: the credentials, the digest that
/ping reports, the certificate authorities, and the hash of the new pods for each analysis step. A sealed value that changes
restarts the pods through a canary.
*/}}
{{- define "core-service.rollout" -}}
{{- $root := .root -}}
{{- $rollout := .rollout -}}
{{- $v := index $root.Values "vilna-service" -}}
{{- $container := first $rollout.spec.template.spec.containers -}}
{{- $digest := dict "name" "BUILD_DIGEST" "value" $v.image.digest -}}
{{- $_ := set $container "env" (prepend (include "core-service.env" $root | fromYamlArray) $digest) -}}
{{- $_ := set $container "volumeMounts" (concat $container.volumeMounts (include "core-service.mounts" $root | fromYamlArray)) -}}
{{- $_ := set $rollout.spec.template.spec "volumes" (concat $rollout.spec.template.spec.volumes (include "core-service.volumes" $root | fromYamlArray)) -}}
{{- if $root.Values.kafka.enabled -}}
{{- $_ := set $rollout.spec.template.metadata.labels "vilna.io/egress-kafka" "true" -}}
{{- end -}}
{{- if $root.Values.sealedSecret.enabled -}}
{{- $sum := toJson $root.Values.sealedSecret.encryptedData | sha256sum -}}
{{- $_ := set $rollout.spec.template.metadata.annotations "checksum/sealed-secret" $sum -}}
{{- end -}}
{{- $hash := dict "name" "canary-hash" "valueFrom" (dict "podTemplateHashValue" "Latest") -}}
{{- range $step := $rollout.spec.strategy.canary.steps -}}
{{- /* The template route-register of the library takes no argument. */ -}}
{{- if and $step.analysis (ne (first $step.analysis.templates).templateName "route-register") -}}
{{- $_ := set $step.analysis "args" (list $hash) -}}
{{- end -}}
{{- end -}}
{{- toYaml $rollout -}}
{{- end -}}

{{/* The names of the worker. Not those of the service, which would route requests to it. */}}
{{- define "core-service.workerSelector" -}}
app.kubernetes.io/name: {{ index .Values "vilna-service" "name" }}-worker
app.kubernetes.io/instance: {{ .Release.Name }}
{{- end -}}

{{/* What a pod needs to reach Kafka. It wins over the ConfigMap, which says `sync://`. */}}
{{- define "core-service.kafkaEnv" -}}
{{- $k := .Values.kafka -}}
{{- if not (has "KAFKA_SASL_PASSWORD" .Values.credentials.keys) -}}
{{- fail "kafka.enabled needs KAFKA_SASL_PASSWORD in credentials.keys" -}}
{{- end -}}
- { name: MESSAGE_BROKER_ADDRESS, value: {{ splitList "," $k.bootstrapServers | first | quote }} }
- { name: DOMAIN_EVENTS_TRANSPORT_DSN, value: kafka://core.events.v1 }
- { name: FAILED_DOMAIN_EVENTS_TRANSPORT_DSN, value: kafka://core.events.v1.retry }
- { name: DEAD_DOMAIN_EVENTS_TRANSPORT_DSN, value: kafka://core.events.v1.dlq }
- { name: CACHE_REFRESH_TRANSPORT_DSN, value: kafka://core.cache-refresh.v1 }
- { name: FAILED_CACHE_REFRESH_TRANSPORT_DSN, value: kafka://core.cache-refresh.v1.retry }
- { name: KAFKA_BOOTSTRAP_SERVERS, value: {{ $k.bootstrapServers | quote }} }
- { name: KAFKA_SECURITY_PROTOCOL, value: sasl_ssl }
- { name: KAFKA_SASL_MECHANISM, value: SCRAM-SHA-512 }
- { name: KAFKA_SASL_USERNAME, value: {{ $k.username | quote }} }
- { name: KAFKA_SSL_CA_FILE, value: /etc/kafka-ca/ca.crt }
{{- end -}}

{{/*
The certificate authorities that the platform copies into the namespace, as a list of the name of the volume and
its ConfigMap. Each is mounted at /etc/<name>/ca.crt.
*/}}
{{- define "core-service.authorities" -}}
{{- $found := list -}}
{{- with .Values.database.caConfigMap -}}
{{- $found = append $found (dict "name" "databases-ca" "configMap" .) -}}
{{- end -}}
{{- with .Values.valkey.caConfigMap -}}
{{- $found = append $found (dict "name" "valkey-ca" "configMap" .) -}}
{{- end -}}
{{- if .Values.kafka.enabled -}}
{{- $found = append $found (dict "name" "kafka-ca" "configMap" .Values.kafka.caConfigMap) -}}
{{- end -}}
{{- toYaml $found -}}
{{- end -}}

{{- define "core-service.mounts" -}}
{{- range $authority := include "core-service.authorities" . | fromYamlArray }}
- { name: {{ $authority.name }}, mountPath: /etc/{{ $authority.name }}, readOnly: true }
{{- end }}
{{- end -}}

{{- define "core-service.volumes" -}}
{{- range $authority := include "core-service.authorities" . | fromYamlArray }}
- { name: {{ $authority.name }}, configMap: { name: {{ $authority.configMap | quote }} } }
{{- end }}
{{- end -}}

{{/*
DATABASE_URL of one login: (dict "root" . "host" "username"). Kubernetes puts the password in, so the rest stays
readable and the schema of the values can check the host. A cluster with sealed secrets always checks the certificate.
*/}}
{{- define "core-service.databaseUrl" -}}
{{- $d := .root.Values.database -}}
{{- $tls := "sslmode=require" -}}
{{- if $d.caConfigMap -}}
{{- $tls = "sslmode=verify-full&sslrootcert=/etc/databases-ca/ca.crt" -}}
{{- else if .root.Values.sealedSecret.enabled -}}
{{- fail "database.caConfigMap is missing: a password would go to a server that nobody checked" -}}
{{- end -}}
{{- printf "postgresql://%s:$(DATABASE_PASSWORD)@%s:5432/%s?%s&serverVersion=19&charset=utf8" .username .host $d.name $tls -}}
{{- end -}}

{{/* REDIS_URL. A Sentinel wants the same login as the server, which `auth` holds. */}}
{{- define "core-service.valkeyUrl" -}}
{{- $k := .Values.valkey -}}
{{- $scheme := "redis" -}}
{{- $query := printf "timeout=%v&read_timeout=%v" $k.connectTimeout $k.readTimeout -}}
{{- if $k.caConfigMap -}}
{{- $scheme = "rediss" -}}
{{- $query = printf "%s&ssl[cafile]=/etc/valkey-ca/ca.crt" $query -}}
{{- else if .Values.sealedSecret.enabled -}}
{{- fail "valkey.caConfigMap is missing: a password would go to a server that nobody checked" -}}
{{- end -}}
{{- with $k.sentinel -}}
{{- $query = printf "%s&sentinel=%s&auth[]=%s&auth[]=$(VALKEY_PASSWORD)" $query . $k.username -}}
{{- end -}}
{{- printf "%s://%s:$(VALKEY_PASSWORD)@%s/0?%s" $scheme $k.username $k.address $query -}}
{{- end -}}

{{/*
What a pod of the service gets besides its ConfigMap. A password stands before the URL that repeats it, or Kubernetes
would not put it in.
*/}}
{{- define "core-service.env" -}}
{{- range $key := .Values.credentials.keys }}
- { name: {{ $key }}, valueFrom: { secretKeyRef: { name: {{ $.Values.credentials.secretName | quote }}, key: {{ $key }} } } }
{{- end }}
- name: DATABASE_URL
  value: {{ include "core-service.databaseUrl" (dict "root" . "host" .Values.database.host "username" .Values.database.username) | quote }}
- name: REDIS_URL
  value: {{ include "core-service.valkeyUrl" . | quote }}
{{- if .Values.kafka.enabled }}
{{ include "core-service.kafkaEnv" . }}
{{- end }}
{{- end -}}

{{/*
The routes of the service in the API gateway, as the client `route-register` reads them. files/routes.json is a copy of
deploy/routes/core-service.json, which a test compares. This adds what depends on the environment.
*/}}
{{- define "core-service.gatewayRoutes" -}}
{{- $g := .Values.gatewayRoutes -}}
{{- $routes := list -}}
{{- range $route := (.Files.Get "files/routes.json" | fromJson).routes -}}
{{- $_ := unset $route "upstreamId" -}}
{{- $_ := set $route "upstream" $route.service -}}
{{- $_ := set $route.cors "origins" $g.origins -}}
{{- $routes = append $routes $route -}}
{{- end -}}
{{- dict "host" (required "gatewayRoutes.host is missing" $g.host) "routes" $routes | toJson -}}
{{- end -}}
