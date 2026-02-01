# Deployment Guide

This document provides comprehensive instructions for deploying the FFIdeal application to staging and production environments using automated CI/CD pipelines.

## Table of Contents

- [Prerequisites](#prerequisites)
- [GitHub Environment Setup](#github-environment-setup)
- [Deployment Process](#deployment-process)
- [Rollback Procedures](#rollback-procedures)
- [Troubleshooting](#troubleshooting)
- [Manual Deployment](#manual-deployment)

---

## Prerequisites

### Required Access

- **GitHub Repository**: Admin access to configure environments and secrets
- **Hosting Server**: SFTP/FTPS access with deployment credentials
- **Database**: Separate database instances for staging and production
- **Telegram Bot Tokens**: Separate bot tokens for staging and production environments

### Local Development Requirements

- **Node.js**: Version 20.x or higher
- **PHP**: Version 7.4+ (recommended 8.0+)
- **MySQL**: Version 5.7+ or 8.0+
- **Git**: For version control

### Server Requirements

- **Web Server**: Apache or Nginx with PHP support
- **PHP Extensions**: `mysqli`, `openssl`
- **SFTP/FTPS Access**: Port 22 (SFTP) or 21 (FTPS)
- **Directory Permissions**: Write access to deployment directory (typically `/public_html/`)

---

## GitHub Environment Setup

### Step 1: Create GitHub Environments

1. Navigate to your repository on GitHub
2. Go to **Settings** > **Environments**
3. Click **New environment**

#### Create Staging Environment

1. Name: `staging`
2. **Protection rules**: None (automatic deployments)
3. Click **Configure environment**

#### Create Production Environment

1. Name: `production`
2. **Protection rules**:
   - Enable **Required reviewers**
   - Add at least one reviewer
   - Enable **Prevent self-review** (recommended)
3. Click **Configure environment**

### Step 2: Configure Environment Secrets

#### Staging Environment Secrets

Navigate to **Settings** > **Environments** > **staging** > **Add secret**

**Deployment Secrets:**
- `FTP_SERVER`: Your SFTP/FTPS server hostname (e.g., `ftp.example.com`)
- `FTP_USERNAME`: SFTP username with deployment permissions
- `FTP_PASSWORD`: SFTP password (avoid special characters like quotes)

**PHP Runtime Secrets:**
- `DB_HOST`: Staging database hostname (e.g., `localhost` or `staging-db.example.com`)
- `DB_NAME`: Staging database name
- `DB_USER`: Staging database username
- `DB_PASSWORD`: Staging database password
- `TG_DRIVER_TOKEN`: Telegram driver bot token (staging bot)
- `TG_AUTH_TOKEN`: Telegram auth bot token (staging bot)
- `APP_ENV`: Set to `staging`
- `APP_DEBUG`: Set to `true`

#### Production Environment Secrets

Navigate to **Settings** > **Environments** > **production** > **Add secret**

Configure the same secrets as staging, but with **production values**:
- Use production database credentials
- Use production Telegram bot tokens
- Set `APP_ENV` to `production`
- Set `APP_DEBUG` to `false`

**CRITICAL**: Never use the same database credentials or bot tokens for staging and production!

### Step 3: Verify Environment Configuration

1. Go to **Settings** > **Environments**
2. Confirm both `staging` and `production` environments exist
3. Verify `production` has required reviewers enabled
4. Check that all secrets are configured (should show count, not values)

---

## Deployment Process

### Automated Staging Deployment

The staging environment deploys automatically on every push to `main` or `develop` branches.

**Trigger Workflow:**

```bash
# Commit your changes
git add .
git commit -m "Your commit message"

# Push to trigger deployment
git push origin main  # or develop
```

**Workflow Steps:**

1. **Checkout Repository**: Clones the latest code
2. **Setup Node.js**: Installs Node.js 20 with npm caching
3. **Install Dependencies**: Runs `npm ci` in the `client/` directory
4. **Build Frontend**: Executes `npm run build -- --mode staging`
5. **Deploy via SFTP**: Uploads files to staging server using FTPS protocol

**Monitor Deployment:**

1. Go to **Actions** tab in GitHub repository
2. Click on the latest **Deploy to Staging** workflow run
3. View real-time logs for each step
4. Deployment is successful when all steps show green checkmarks

### Production Deployment

Production deployments require manual approval due to protection rules.

**Initiate Production Deployment:**

1. Create a production-ready workflow (`.github/workflows/deploy-production.yml`)
2. Push changes to trigger the workflow
3. A reviewer must approve the deployment in the GitHub UI
4. Workflow proceeds after approval

**Note**: Production deployment workflow is not included by default. Copy and modify `deploy-staging.yml`, changing:
- `environment: production`
- `npm run build -- --mode production`
- Update `server-dir` if production uses different path

---

## Rollback Procedures

### Method 1: Re-run Previous Successful Workflow

**Best for**: Quick rollback to last known good state

1. Go to **Actions** tab in GitHub repository
2. Find the last successful **Deploy to Staging** workflow
3. Click on the workflow run
4. Click **Re-run all jobs** button (top right)
5. Confirm re-run
6. Previous version will be redeployed

### Method 2: Git Revert and Redeploy

**Best for**: Rolling back specific commits

```bash
# Revert the problematic commit
git revert <commit-hash>

# Push to trigger new deployment
git push origin main
```

### Method 3: Manual SFTP Rollback

**Best for**: Emergency situations when GitHub Actions is unavailable

#### Prerequisites:
- SFTP client (FileZilla, Cyberduck, or command-line)
- Server credentials (from GitHub Secrets)
- Backup of previous deployment

#### Steps:

```bash
# Connect via SFTP
sftp username@ftp.example.com

# Navigate to deployment directory
cd /public_html

# Download current version as backup (optional)
get -r . ./backup_$(date +%Y%m%d_%H%M%S)

# Upload previous version from local backup
put -r ./previous_backup/* .

# Disconnect
exit
```

### Method 4: Emergency Hotfix

**Best for**: Critical bugs requiring immediate fix

```bash
# Create hotfix branch
git checkout -b hotfix/critical-issue main

# Make minimal fix
# ... edit files ...

# Commit and push
git add .
git commit -m "hotfix: Fix critical issue"
git push origin hotfix/critical-issue

# Merge to main to trigger deployment
git checkout main
git merge hotfix/critical-issue
git push origin main
```

### Post-Rollback Verification

After any rollback, verify the site is working:

1. **Test homepage**: Visit the site and check for errors
2. **Check browser console**: Look for JavaScript errors
3. **Test critical flows**: Login, key user actions
4. **Verify API endpoints**: Test backend functionality
5. **Monitor logs**: Check server logs for errors

---

## Troubleshooting

### Build Failures

**Symptom**: Workflow fails at "Build frontend" step

**Common Causes:**
- Missing dependencies in `package.json`
- Syntax errors in JavaScript/CSS
- Vite configuration issues
- Missing environment variables

**Solution:**

```bash
# Test build locally
cd client
npm ci
npm run build -- --mode staging

# Fix any errors shown
# Commit and push fixes
```

### SFTP Connection Issues

**Symptom**: Workflow fails at "Deploy via SFTP" step with connection error

**Common Causes:**
- Incorrect FTP_SERVER secret (wrong hostname/IP)
- Wrong FTP_USERNAME or FTP_PASSWORD
- Firewall blocking port 22 (SFTP) or 21 (FTPS)
- Server is down or maintenance mode

**Solution:**

1. **Verify credentials**: Test SFTP connection locally
   ```bash
   sftp username@ftp.example.com
   ```

2. **Check server status**: Contact hosting provider

3. **Update secrets**: If credentials changed
   - Go to **Settings** > **Environments** > **staging**
   - Update `FTP_SERVER`, `FTP_USERNAME`, or `FTP_PASSWORD`

4. **Verify protocol**: Ensure workflow uses `protocol: ftps` or server supports SFTP

### Missing GitHub Secrets

**Symptom**: Workflow fails with error like "secret not found" or undefined variable

**Common Causes:**
- Secret not configured in GitHub environment
- Typo in secret name
- Secret configured in repository (not environment)

**Solution:**

1. Go to **Settings** > **Environments** > **staging** (or production)
2. Verify all required secrets are listed:
   - FTP_SERVER, FTP_USERNAME, FTP_PASSWORD
   - DB_HOST, DB_NAME, DB_USER, DB_PASSWORD
   - TG_DRIVER_TOKEN, TG_AUTH_TOKEN
   - APP_ENV, APP_DEBUG
3. Add any missing secrets
4. Re-run the workflow

### Site Not Loading After Deployment

**Symptom**: Deployment succeeds but site shows errors or doesn't load

**Common Causes:**
- `.env` file missing on server (PHP runtime variables)
- Database connection issues
- Incorrect file permissions
- Missing PHP extensions

**Solution:**

1. **Check server logs**: Look for PHP errors
   ```bash
   tail -f /var/log/apache2/error.log  # or nginx error log
   ```

2. **Verify .env file exists on server**:
   ```bash
   ssh user@server.com
   cd /public_html
   ls -la .env
   ```

   If missing, create manually with runtime secrets from GitHub environment

3. **Test database connection**:
   ```bash
   php -r "
   mysqli_connect('DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME')
     or die('Connection failed: ' . mysqli_connect_error());
   echo 'Connected successfully';
   "
   ```

4. **Check file permissions**:
   ```bash
   chmod 755 /public_html
   chmod 644 /public_html/*.php
   ```

### Frontend Assets Not Loading

**Symptom**: Site loads but CSS/JS files return 404 errors

**Common Causes:**
- `client/dist/` directory not deployed
- Incorrect asset paths in HTML
- Build output to wrong directory

**Solution:**

1. **Verify dist/ directory exists on server**:
   ```bash
   ssh user@server.com
   ls -la /public_html/client/dist/
   ```

2. **Check Vite build output locally**:
   ```bash
   cd client
   npm run build -- --mode staging
   ls -la dist/
   ```

3. **Verify asset paths**: Check HTML source for correct paths

4. **Re-run deployment**: Force full upload
   - Delete `.ftp-deploy-sync-state.json` from server
   - Re-run GitHub Actions workflow

### Environment Variables Not Applied

**Symptom**: Application uses wrong configuration (e.g., production API in staging)

**Common Causes:**
- Wrong `--mode` flag in build command
- `.env.staging` or `.env.production` missing or incorrect
- Vite not replacing variables (missing `VITE_` prefix)

**Solution:**

1. **Verify environment files exist**:
   ```bash
   ls -la .env.staging .env.production
   ```

2. **Check variable prefix**: All frontend vars must start with `VITE_`
   ```env
   VITE_API_URL=...  ✓ Correct
   API_URL=...       ✗ Wrong (won't be exposed)
   ```

3. **Rebuild with correct mode**:
   ```bash
   cd client
   npm run build -- --mode staging
   ```

4. **Verify in build output**: Check `dist/assets/*.js` contains replaced values

---

## Manual Deployment

For situations where automated deployment is not available or preferred.

### Prerequisites

- SFTP client installed (FileZilla, Cyberduck, WinSCP, or command-line `sftp`)
- Server credentials (hostname, username, password)
- Built application files

### Build Application Locally

```bash
# Navigate to client directory
cd client

# Install dependencies
npm ci

# Build for staging
npm run build -- --mode staging

# Or build for production
npm run build -- --mode production

# Verify build output
ls -la dist/
```

### Deploy via SFTP Client (FileZilla Example)

1. **Connect to server**:
   - Host: `sftp://ftp.example.com`
   - Username: Your FTP username
   - Password: Your FTP password
   - Port: 22 (SFTP) or 21 (FTPS)

2. **Navigate to deployment directory**:
   - Remote site: `/public_html/`

3. **Upload files**:
   - Select all files in project root (excluding `.git`, `node_modules`)
   - Drag to remote directory
   - Overwrite existing files when prompted

4. **Verify upload**:
   - Check that all PHP files are present
   - Verify `client/dist/` directory uploaded
   - Confirm `.env` is NOT uploaded (should be on server already)

### Deploy via Command-Line SFTP

```bash
# Connect to server
sftp username@ftp.example.com

# Navigate to deployment directory
cd /public_html

# Upload files (from project root)
put -r * .

# Exclude sensitive files manually
# Do NOT upload: .env, node_modules/, .git/

# Disconnect
exit
```

### Post-Deployment Steps

1. **Create/update .env file on server** (if not exists):
   ```bash
   ssh username@server.com
   cd /public_html
   nano .env
   ```

   Copy values from `.env.example` and fill with actual secrets

2. **Set correct file permissions**:
   ```bash
   chmod 755 /public_html
   chmod 644 /public_html/*.php
   chmod 600 /public_html/.env
   ```

3. **Test the deployment**:
   - Visit the site URL
   - Check browser console for errors
   - Test key functionality

---

## Best Practices

### Before Deploying

- [ ] Test build locally: `cd client && npm run build -- --mode staging`
- [ ] Run any existing tests: `npm test` (if applicable)
- [ ] Review changes: `git diff` to verify no secrets committed
- [ ] Check workflow syntax: Use YAML validator if modified
- [ ] Verify environment-specific variables in `.env.staging` or `.env.production`

### After Deploying

- [ ] Monitor GitHub Actions workflow completion
- [ ] Check deployment logs for errors
- [ ] Visit staging/production site to verify loading
- [ ] Test critical user flows
- [ ] Check browser console for JavaScript errors
- [ ] Monitor server logs for PHP errors (first few minutes)

### Security Checklist

- [ ] Never commit `.env` files to git (use `.env.example` instead)
- [ ] Use separate database credentials for staging and production
- [ ] Use separate Telegram bot tokens for each environment
- [ ] Store all secrets in GitHub Environment secrets, not repository secrets
- [ ] Use SFTP/FTPS protocol, never plain FTP
- [ ] Enable required reviewers for production environment
- [ ] Regularly rotate SFTP and database passwords
- [ ] Audit GitHub Actions logs for sensitive data exposure

### Database Migrations

**Note**: Database migrations are NOT automated. Manual process required.

**Before deploying with schema changes:**

1. **Backup production database**:
   ```bash
   mysqldump -u username -p database_name > backup_$(date +%Y%m%d).sql
   ```

2. **Test migrations on staging**:
   - Apply SQL changes to staging database
   - Test application functionality
   - Verify data integrity

3. **Apply to production**:
   - During low-traffic period
   - Apply same SQL changes
   - Immediately test critical flows

4. **Rollback plan**:
   - Keep backup SQL file
   - Document reverse migration SQL
   - Be prepared to restore from backup

---

## Getting Help

### Workflow Logs

Access detailed logs in GitHub:
1. Go to **Actions** tab
2. Click on failed workflow run
3. Click on failed step to expand logs
4. Look for error messages (usually in red)

### Server Logs

SSH into server and check logs:
```bash
# Apache
tail -f /var/log/apache2/error.log

# Nginx
tail -f /var/log/nginx/error.log

# PHP-FPM
tail -f /var/log/php-fpm/error.log
```

### Contact Information

- **Hosting Support**: Contact your hosting provider for SFTP/server issues
- **GitHub Support**: For GitHub Actions or environment configuration issues
- **Development Team**: For application code or build issues

---

## Appendix

### File Exclusions in Automated Deployment

The following files/directories are automatically excluded from deployment:

- `.git*` - Git repository files
- `node_modules/` - Node.js dependencies (not needed on server)
- `.env` - Environment file (must be created manually on server)
- `.env.local` - Local environment overrides
- `.env.*.local` - Environment-specific local overrides
- `tests/` - Test files
- `.auto-claude/` - Development tools

### Environment Variable Reference

**Frontend (Build-time - Vite):**
- `VITE_API_URL`: API endpoint URL
- `VITE_APP_ENV`: Environment name (staging/production)
- `VITE_APP_DEBUG`: Debug mode flag (true/false)

**Backend (Runtime - PHP):**
- `DB_HOST`: Database hostname
- `DB_NAME`: Database name
- `DB_USER`: Database username
- `DB_PASSWORD`: Database password
- `TG_DRIVER_TOKEN`: Telegram driver bot token
- `TG_AUTH_TOKEN`: Telegram auth bot token
- `APP_ENV`: Application environment
- `APP_DEBUG`: Debug mode flag

### Useful Commands

```bash
# Check if .env is properly ignored
git status --porcelain | grep .env

# Verify workflow YAML syntax
python -c "import yaml; yaml.safe_load(open('.github/workflows/deploy-staging.yml'))"

# Test SFTP connection
sftp username@ftp.example.com

# Check deployed files on server
ssh username@server.com "ls -la /public_html/"

# View recent deployment logs
gh run list --workflow=deploy-staging.yml --limit 5

# Re-run failed workflow
gh run rerun <run-id>
```

---

**Document Version**: 1.0
**Last Updated**: 2026-01-21
**Maintained By**: Development Team
