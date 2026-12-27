# Feature Flags

A flag turns new behaviour on without a deploy (story S15.5, ADR-39 of bootstrap-infrastructure). The flags of this service live here, in `deploy/flags/test.yaml` and `deploy/flags/prod.yaml`. The flag relay of the platform reads the files and answers over OFREP, the open protocol of OpenFeature.

**Every flag is off today.** The platform has no running relay, and `FEATURE_FLAGS_URL` is empty. The service then asks nobody.

## Use a Flag

1. Add the flag to both files, switched off, as `core-service.<name>` in small letters and hyphens.
2. Ask for it through `App\Shared\Application\Resolver\FeatureFlagResolverInterface`:

```php
if ($this->featureFlags->isEnabled('core-service.new-search', $userId)) {
    // new behaviour
}
```

3. Test both answers with a fake of the interface.

`make helper-tests` checks the files with `scripts/flags_lint.py`: every flag that `src/` names must exist in both environments, and every flag is off. Write the name in full, because the check cannot find a name that is put together. Rollouts and rules for single users are refused until the guard of story S15.8 can check them.

| Flag                        | What it decides                                                               | Who asks                |
| --------------------------- | ----------------------------------------------------------------------------- | ----------------------- |
| `core-service.k8s-exposure` | Which users reach this service ([exposure](operational.md#exposure-in-steps)) | Its callers, not itself |

## When the Relay Does Not Answer

The flag is off, and the log has the warning `The feature flag is off, because the relay gave no answer`. The same happens for an unknown flag and every error. An answer other than `true` is off too, without a warning.

A question takes about 0.09 seconds at most. Without an answer each question costs this time, so ask once per request and never in a loop.

The relay gets the SHA-256 of the user id, never the id, because it may log the key. Pass the UUID of the user only: the hash of an email address could be guessed.

The client was tested by hand on 2026-12-27 with the relay that the platform pins (GO Feature Flag 1.59.1) and these files: on, off, killed and unknown flags gave the right answer in about 0.5 ms, and a stopped relay took 93 ms at most. This was the command line of PHP with 100 questions, not a FrankenPHP worker, so that measurement of issue 407 is still open.

## Switch On

1. The platform runs the relay and lists both files of this repository as sources.
2. The tenant entry of core-service allows the egress class `flags`, and the pods carry the label `vilna.io/egress-flags: "true"`.
3. Set `FEATURE_FLAGS_URL` in the values file of the environment to `http://flags.flags.svc.cluster.local:1031`.

## Why No OpenFeature SDK

The platform did not test a provider for PHP and names a plain OFREP call as the way out. The interface keeps the choice open: an SDK would replace one class.

Learn more about [Core Service on the platform](platform.md).
