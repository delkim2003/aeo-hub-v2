# Deployer — AEO Hub V2

Kurzanleitung für das Deployer-Rezept (`deploy/deployer/deploy.php`).

Ablauf, Rollback, Retention und Proben stehen nur noch in [`deploy/RUNBOOK.md`](../RUNBOOK.md).
Die verbindliche Umsetzung ist [`deploy.php`](deploy.php) (Deployer 8).

## Aufruf

Regulär über GitHub Actions (`deploy-releases.yml`) oder `deploy/deploy_chain_full.sh`.
Der Workflow ruft auf:

```bash
tools/vendor/bin/dep deploy production -f deploy/deployer/deploy.php -o build_path="$GITHUB_WORKSPACE"
```
