# [0.24.0](https://github.com/VilnaCRM-Org/core-service/compare/v0.23.0...v0.24.0) (2026-12-27)


### Features

* **#421:** reject duplicate customer types and statuses ([#438](https://github.com/VilnaCRM-Org/core-service/issues/438)) ([d4c24c2](https://github.com/VilnaCRM-Org/core-service/commit/d4c24c2d38c13dd21de6ce795e8f4a1ef9605a61)), closes [#421](https://github.com/VilnaCRM-Org/core-service/issues/421)



# [0.23.0](https://github.com/VilnaCRM-Org/core-service/compare/v0.9.0...v0.23.0) (2026-12-27)


### Bug Fixes

* **ci:** repair core service workflows ([#217](https://github.com/VilnaCRM-Org/core-service/issues/217)) ([3905b6a](https://github.com/VilnaCRM-Org/core-service/commit/3905b6ad3959aa2422f53d7b7fc8944c63cb8f6f))
* Codespaces git identity and install bats ([#104](https://github.com/VilnaCRM-Org/core-service/issues/104)) ([2a7a730](https://github.com/VilnaCRM-Org/core-service/commit/2a7a730eae33798571854aafb81e1f1aa204b636))
* safeguard infinite retry strategy ([#193](https://github.com/VilnaCRM-Org/core-service/issues/193)) ([12f6d60](https://github.com/VilnaCRM-Org/core-service/commit/12f6d60a157c0c1eeb3ab68c4cc60f243a079a30))
* **security:** add HTTP security headers at the Caddy edge ([#219](https://github.com/VilnaCRM-Org/core-service/issues/219)) ([#226](https://github.com/VilnaCRM-Org/core-service/issues/226)) ([768c22b](https://github.com/VilnaCRM-Org/core-service/commit/768c22b4767a864e1373842ec606460d59e7a6c8))
* **security:** disable GraphQL introspection and GraphiQL in production ([#225](https://github.com/VilnaCRM-Org/core-service/issues/225)) ([6010d7e](https://github.com/VilnaCRM-Org/core-service/commit/6010d7e9492e594a73aca45abd69a2e709fa8402))
* **security:** gate Schemathesis cleanup listener to non-prod ([#223](https://github.com/VilnaCRM-Org/core-service/issues/223)) ([#229](https://github.com/VilnaCRM-Org/core-service/issues/229)) ([172123e](https://github.com/VilnaCRM-Org/core-service/commit/172123ee6bd944e14f3d8480d3584ebcaf819570))
* **security:** normalize customer email to lowercase (case-insensitive) ([#232](https://github.com/VilnaCRM-Org/core-service/issues/232)) ([b5e0ec5](https://github.com/VilnaCRM-Org/core-service/commit/b5e0ec517bd616f0d6d67a526a942193188468b6))
* **security:** replace unsafe reflection in UlidFilterProcessor with allow-list ([#222](https://github.com/VilnaCRM-Org/core-service/issues/222)) ([#227](https://github.com/VilnaCRM-Org/core-service/issues/227)) ([0035532](https://github.com/VilnaCRM-Org/core-service/commit/0035532aa5cabda28a4365a0547a7e759fff26e4))
* **security:** use a CSPRNG for domain event IDs ([#228](https://github.com/VilnaCRM-Org/core-service/issues/228)) ([c97b335](https://github.com/VilnaCRM-Org/core-service/commit/c97b3353941a3a6c2ded49188db69b5a59f26815))


### Features

* **#401:** prepare core-service for Kubernetes and move it to PostgreSQL 19 ([#436](https://github.com/VilnaCRM-Org/core-service/issues/436)) ([ad348e6](https://github.com/VilnaCRM-Org/core-service/commit/ad348e6b53bae57ff810c8c02d8a2f439d78ec90)), closes [#401](https://github.com/VilnaCRM-Org/core-service/issues/401)
* **#401:** send messages through Kafka ([#437](https://github.com/VilnaCRM-Org/core-service/issues/437)) ([45bb1b0](https://github.com/VilnaCRM-Org/core-service/commit/45bb1b062903ca14f97f94cc6d736e6aaa0f308f)), closes [#401](https://github.com/VilnaCRM-Org/core-service/issues/401)
* add autonomous BMAD planning skill ([#152](https://github.com/VilnaCRM-Org/core-service/issues/152)) ([e2292e8](https://github.com/VilnaCRM-Org/core-service/commit/e2292e83dee4bd75e97a9988326bd738c86359c5))
* add BMALPH for workspace and local agent development ([#149](https://github.com/VilnaCRM-Org/core-service/issues/149)) ([77ebf5a](https://github.com/VilnaCRM-Org/core-service/commit/77ebf5a03f4a5462fa99ec9552af1e4c48fe327d))
* add layered cache invalidation refresh ([#184](https://github.com/VilnaCRM-Org/core-service/issues/184)) ([3f3fed0](https://github.com/VilnaCRM-Org/core-service/commit/3f3fed0393e7ccd7be9fba85eeb499237226715c))
* **codespaces:** migrate bootstrap to Claude CLI + MiniMax M2.5 ([#135](https://github.com/VilnaCRM-Org/core-service/issues/135)) ([8e893df](https://github.com/VilnaCRM-Org/core-service/commit/8e893df274e77520d18d5a8c7554a1badf6a8805))
* **deps:** bump brace-expansion from 1.1.12 to 1.1.13 in /tests/Load ([#150](https://github.com/VilnaCRM-Org/core-service/issues/150)) ([74568fa](https://github.com/VilnaCRM-Org/core-service/commit/74568fa61b988f05d568a41dc58e7756eedca20e))
* **deps:** bump flatted from 3.3.3 to 3.4.2 in /tests/Load ([#143](https://github.com/VilnaCRM-Org/core-service/issues/143)) ([2be3283](https://github.com/VilnaCRM-Org/core-service/commit/2be3283c32a8de8aec62f01c656e472a138b7b5b))
* **deps:** bump lodash from 4.17.23 to 4.18.1 in /tests/Load ([#160](https://github.com/VilnaCRM-Org/core-service/issues/160)) ([0347a2c](https://github.com/VilnaCRM-Org/core-service/commit/0347a2c6aac423555f93845c09fb53943875a3d1))
* **deps:** bump minimatch from 3.1.2 to 3.1.5 in /tests/Load ([#132](https://github.com/VilnaCRM-Org/core-service/issues/132)) ([ff9e2b4](https://github.com/VilnaCRM-Org/core-service/commit/ff9e2b41f4d7dc6940f4532e3a2c03da529953e8))
* **deps:** bump picomatch from 2.3.1 to 2.3.2 in /tests/Load ([#147](https://github.com/VilnaCRM-Org/core-service/issues/147)) ([5b80cf8](https://github.com/VilnaCRM-Org/core-service/commit/5b80cf89266fde83a346d47e1644987cff9b36e3))
* **deps:** bump symfony/cache from 7.4.8 to 7.4.12 ([#207](https://github.com/VilnaCRM-Org/core-service/issues/207)) ([8b5dc0b](https://github.com/VilnaCRM-Org/core-service/commit/8b5dc0bc54848a17451b19c9418470c06d933e6b))
* **deps:** bump symfony/http-kernel from 7.4.10 to 7.4.13 ([#206](https://github.com/VilnaCRM-Org/core-service/issues/206)) ([7621216](https://github.com/VilnaCRM-Org/core-service/commit/7621216db110ace9b938f0308fcbbe20be487f0a))
* **deps:** bump symfony/routing from 7.4.8 to 8.1.0 ([#214](https://github.com/VilnaCRM-Org/core-service/issues/214)) ([cdc8b86](https://github.com/VilnaCRM-Org/core-service/commit/cdc8b8600c6038b10fd2fb25f425535eddf8bc11))
* **deps:** bump symfony/yaml from 7.4.10 to 7.4.12 ([#208](https://github.com/VilnaCRM-Org/core-service/issues/208)) ([12a8c02](https://github.com/VilnaCRM-Org/core-service/commit/12a8c025b7580c466057c5e2d895478969ecd03d))
* **deps:** bump the all-deps group across 1 directory with 14 updates ([#136](https://github.com/VilnaCRM-Org/core-service/issues/136)) ([ddf6335](https://github.com/VilnaCRM-Org/core-service/commit/ddf63354165e3404a392b0a4e232f2a44c5fa629))
* **deps:** bump the all-deps group across 1 directory with 19 updates ([#162](https://github.com/VilnaCRM-Org/core-service/issues/162)) ([eca5f9d](https://github.com/VilnaCRM-Org/core-service/commit/eca5f9d526cfd32a10388a31786bffe150b1f18c))
* **deps:** bump the all-deps group across 1 directory with 19 updates ([#198](https://github.com/VilnaCRM-Org/core-service/issues/198)) ([6b5ca8d](https://github.com/VilnaCRM-Org/core-service/commit/6b5ca8d6e8bb6144644d0b5dfee9b0daa081e458))
* **deps:** bump the all-deps group across 1 directory with 19 updates ([#210](https://github.com/VilnaCRM-Org/core-service/issues/210)) ([a9c4754](https://github.com/VilnaCRM-Org/core-service/commit/a9c4754cb11b78246a8cf12c475223417bf68059))
* **deps:** bump the all-deps group across 1 directory with 5 updates ([#216](https://github.com/VilnaCRM-Org/core-service/issues/216)) ([f33c674](https://github.com/VilnaCRM-Org/core-service/commit/f33c67494645b8ba8648f4c31928f961b085a236))
* **deps:** bump twig/twig from 3.24.0 to 3.27.1 ([#213](https://github.com/VilnaCRM-Org/core-service/issues/213)) ([ffd060c](https://github.com/VilnaCRM-Org/core-service/commit/ffd060c997b8cbc9f275303d0572ecb9f8bc23e3))
* implement Schemathesis data seeding and validation setup ([d5e54e7](https://github.com/VilnaCRM-Org/core-service/commit/d5e54e794642e44d066bc90ce6b6f7cddc268a27))
* implement worker-mode memory safety harness ([#169](https://github.com/VilnaCRM-Org/core-service/issues/169)) ([bdb80ab](https://github.com/VilnaCRM-Org/core-service/commit/bdb80abeb7f9609cfe33df18ddb37326cf9c7cce))
* publish customer reference events ([#192](https://github.com/VilnaCRM-Org/core-service/issues/192)) ([7e44928](https://github.com/VilnaCRM-Org/core-service/commit/7e44928670d4e8f5187f77d7a9fb359ca53d2ccf))
* replace LocalStack with Floci emulator ([#194](https://github.com/VilnaCRM-Org/core-service/issues/194)) ([24dd067](https://github.com/VilnaCRM-Org/core-service/commit/24dd0670b9d86e58116f3c461b46c62af66a64b5))
* setup Codespaces with Docker Outside of Docker ([#100](https://github.com/VilnaCRM-Org/core-service/issues/100)) ([11cace8](https://github.com/VilnaCRM-Org/core-service/commit/11cace8fa27758a08856d71e8df28725d5788af9))
* support local Coder workspace bootstrap ([#145](https://github.com/VilnaCRM-Org/core-service/issues/145)) ([611fd4f](https://github.com/VilnaCRM-Org/core-service/commit/611fd4fcad636224b9397246833fc6703a03b92b)), closes [#144](https://github.com/VilnaCRM-Org/core-service/issues/144)


### Performance Improvements

* **ci:** parallelize and speed up the CI pipeline ([#234](https://github.com/VilnaCRM-Org/core-service/issues/234)) ([8304100](https://github.com/VilnaCRM-Org/core-service/commit/830410036edd85dd84c20ab5a49a1104bff752a7))
* improve customer write-path performance and benchmark parity ([#174](https://github.com/VilnaCRM-Org/core-service/issues/174)) ([885789a](https://github.com/VilnaCRM-Org/core-service/commit/885789aca86be6fbabeb7f4d96bf961d30bbc5b7))



# [0.9.0](https://github.com/VilnaCRM-Org/core-service/compare/v0.8.0...v0.9.0) (2025-12-21)


### Features

* **#89:** add comprehensive documentation and documentation-creation skill ([#89](https://github.com/VilnaCRM-Org/core-service/issues/89)) ([f240644](https://github.com/VilnaCRM-Org/core-service/commit/f240644c5459274efb4aa52a8eee181148f680d1))



# [0.8.0](https://github.com/VilnaCRM-Org/core-service/compare/v0.7.0...v0.8.0) (2025-12-18)


### Features

* **#85:** add cache-management Skill: Production-Grade Caching with Policies, Invalidation & Testing ([#85](https://github.com/VilnaCRM-Org/core-service/issues/85)) ([bb8bb38](https://github.com/VilnaCRM-Org/core-service/commit/bb8bb380cd3e4106260a7349fe05a19838ffaa74)), closes [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606023661](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606023661) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606023711](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606023711) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043970](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043970) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043981](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043981) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043977](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043977) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043962](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043962) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043988](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043988) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043989](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043989) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606198370](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606198370) [#14](https://github.com/VilnaCRM-Org/core-service/issues/14) [PR#82](https://github.com/PR/issues/82)



# [0.7.0](https://github.com/VilnaCRM-Org/core-service/compare/v0.6.0...v0.7.0) (2025-12-11)


### Features

* **#81:** add skill database query performance analysis index management enhancements ([#82](https://github.com/VilnaCRM-Org/core-service/issues/82)) ([6eae7ff](https://github.com/VilnaCRM-Org/core-service/commit/6eae7ff410c66961be72dfa6aa12ec89f362a522)), closes [#81](https://github.com/VilnaCRM-Org/core-service/issues/81) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606023661](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606023661) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606023711](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606023711) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043970](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043970) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043981](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043981) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043977](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043977) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043962](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043962) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043988](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043988) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606043989](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606043989) [/github.com/VilnaCRM-Org/core-service/pull/81#discussion_r2606198370](https://github.com//github.com/VilnaCRM-Org/core-service/pull/81/issues/discussion_r2606198370) [#14](https://github.com/VilnaCRM-Org/core-service/issues/14)



