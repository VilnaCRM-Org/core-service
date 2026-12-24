{{/* Labels of an object that this chart adds to those of the library. */}}
{{- define "core-service.labels" -}}
{{- include "vilna-service.labels" (dict "root" . "v" (index .Values "vilna-service")) -}}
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
{{- $_ := set (first $rollout.spec.template.spec.containers) "env" $env -}}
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
