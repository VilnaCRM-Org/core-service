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
/ping reports, and the hash of the new pods for each analysis step. A sealed value that changes
restarts the pods through a canary.
*/}}
{{- define "core-service.rollout" -}}
{{- $root := .root -}}
{{- $rollout := .rollout -}}
{{- $v := index $root.Values "vilna-service" -}}
{{- $credentials := $root.Values.credentials -}}
{{- $env := list (dict "name" "BUILD_DIGEST" "value" $v.image.digest) -}}
{{- range $key := $credentials.keys -}}
{{- $ref := dict "name" $credentials.secretName "key" $key -}}
{{- $env = append $env (dict "name" $key "valueFrom" (dict "secretKeyRef" $ref)) -}}
{{- end -}}
{{- $container := first $rollout.spec.template.spec.containers -}}
{{- $_ := set $container "env" (concat $env (include "core-service.kafkaEnv" $root | fromYamlArray)) -}}
{{- if $root.Values.kafka.enabled -}}
{{- $_ := set $container "volumeMounts" (append $container.volumeMounts (include "core-service.kafkaMount" $root | fromYaml)) -}}
{{- $_ := set $rollout.spec.template.spec "volumes" (append $rollout.spec.template.spec.volumes (include "core-service.kafkaVolume" $root | fromYaml)) -}}
{{- $_ := set $rollout.spec.template.metadata.labels "vilna.io/egress-kafka" "true" -}}
{{- end -}}
{{- if $root.Values.sealedSecret.enabled -}}
{{- $sum := toJson $root.Values.sealedSecret.encryptedData | sha256sum -}}
{{- $_ := set $rollout.spec.template.metadata.annotations "checksum/sealed-secret" $sum -}}
{{- end -}}
{{- $hash := dict "name" "canary-hash" "valueFrom" (dict "podTemplateHashValue" "Latest") -}}
{{- range $step := $rollout.spec.strategy.canary.steps -}}
{{- if $step.analysis -}}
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
{{- if not $k.enabled -}}
[]
{{- else -}}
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
{{- end -}}

{{- define "core-service.kafkaMount" -}}
name: kafka-ca
mountPath: /etc/kafka-ca
readOnly: true
{{- end -}}

{{- define "core-service.kafkaVolume" -}}
name: kafka-ca
configMap:
  name: {{ .Values.kafka.caConfigMap | quote }}
{{- end -}}
