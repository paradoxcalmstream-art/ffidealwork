#!/bin/bash
# Verification script for secrets in git history
# Returns 0 (success) if NO secrets are found
# Returns 1 (failure) if secrets ARE found

set -o pipefail

output=$(git log --all -p | grep -iE '(password|token|secret)' | grep -v '.env.example\|VITE_\|example')
exit_code=$?

if [ $exit_code -eq 0 ]; then
    echo "❌ VERIFICATION FAILED: Secrets found in git history"
    exit 1
else
    echo "✅ VERIFICATION PASSED: No secrets found in git history"
    exit 0
fi
