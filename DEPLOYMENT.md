# DEPLOYMENT.md: environments, deployment & configuration

Status: plan (Phase 1). Steps are filled in and verified during Phase 2 and Phase 10.

## Environments
| Env | Where | Purpose | Data |
|---|---|---|---|
| Local | Docker Compose (WordPress, MariaDB, WP-CLI) in the dev container | Development, automated tests | Seeded fake data only |
| Staging | WordPress.com staging site (**Business plan required**) | Integration, payment sandbox, UAT | Copy of production settings, test orders |
| Production | `infinitemalls.wpcomstaging.com` → custom domain later | Live store | Real data |

Until Business is purchased there is **no staging**. Work happens on the unlaunched
production site, payments stay in sandbox, and there's no launch (owner decision 2026-12-09).

## Deployment flow
1. Feature branch → PR → CI (lint, PHPStan, PHPUnit, isolation suite, e2e) must pass.
2. Merge to `main` → WordPress.com GitHub Deployment to **staging**.
3. UAT on staging → owner approval → deploy to production (manual trigger).
4. Post-deploy smoke test (home, product, cart, checkout sandbox, supplier dashboard).
5. Rollback: redeploy previous commit; database changes are forward-only migrations with
   tested down-steps, and a backup is taken before any migration.

**Never sync a staging database to production after launch** (it would overwrite orders).

## Configuration & secrets
- Secrets (PayMongo keys, webhook secrets, courier/API keys) live in WordPress.com-managed
  configuration or wp-config constants, **never in Git** or exported settings.
- Manual wp-admin setting changes are recorded in `docs/settings-log.md`.
- Gateway in sandbox mode until the owner approves live mode.

## Checklist: Phase 2 setup (to be executed after approval)
- [ ] Owner starts Atomic transfer; confirm plugins become manageable
- [ ] GitHub repository created & attached; push this repo
- [ ] Network allowlist for WordPress.org downloads (local stack)
- [ ] Install & activate: WooCommerce, Dokan Lite, Two Factor (others in their phases)
- [ ] WooCommerce: HPOS on, PHP currency, PH store address, units (kg/cm), tax settings (pending accountant)
- [ ] Check WordPress.com limits (memory, execution time, cron, object cache) and record them
- [ ] Connect GitHub Deployments for `supermall-core` and theme
