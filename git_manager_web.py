"""
Git Manager Web — веб-интерфейс для управления Git
Запуск: python git_manager_web.py
Открыть: http://localhost:5000
"""

from flask import Flask, render_template_string, jsonify, request
import subprocess
import os
import json
import re
from datetime import datetime
from pathlib import Path

app = Flask(__name__)

# Путь к репозиторию
REPO_PATH = os.path.dirname(os.path.abspath(__file__))

# Путь к SSH ключам
SSH_DIR = Path.home() / '.ssh'
SSH_KEY_PATH = SSH_DIR / 'id_ed25519_github'
SSH_PUB_KEY_PATH = SSH_DIR / 'id_ed25519_github.pub'

# Файл для хранения changelog
CHANGELOG_FILE = Path(REPO_PATH) / 'CHANGELOG.json'

def run_git(*args):
    """Выполняет git команду"""
    try:
        result = subprocess.run(
            ['git'] + list(args),
            cwd=REPO_PATH,
            capture_output=True,
            text=True,
            encoding='utf-8',
            errors='replace'
        )
        return {
            'success': result.returncode == 0,
            'output': (result.stdout + result.stderr).strip()
        }
    except Exception as e:
        return {'success': False, 'output': str(e)}

def get_changelog():
    """Читает changelog"""
    if CHANGELOG_FILE.exists():
        try:
            return json.loads(CHANGELOG_FILE.read_text(encoding='utf-8'))
        except:
            pass
    return {'version': '0.0.0', 'pending': [], 'releases': []}

def save_changelog(data):
    """Сохраняет changelog"""
    CHANGELOG_FILE.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding='utf-8')

def increment_version(version, bump_type):
    """Увеличивает версию"""
    parts = version.split('.')
    major, minor, patch = int(parts[0]), int(parts[1]), int(parts[2])

    if bump_type == 'major':
        return f'{major + 1}.0.0'
    elif bump_type == 'minor':
        return f'{major}.{minor + 1}.0'
    else:  # patch
        return f'{major}.{minor}.{patch + 1}'

HTML_TEMPLATE = """
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Git Manager</title>
    <style>
        :root {
            --bg-primary: #ffffff;
            --bg-secondary: #f7f7f5;
            --bg-tertiary: #f1f1ef;
            --bg-hover: #ebebea;
            --border: #e3e3e1;
            --border-light: #eeeeec;
            --text-primary: #1f1f1f;
            --text-secondary: #6b6b6b;
            --text-tertiary: #9b9b9b;
            --accent: #2383e2;
            --accent-light: #e8f3fc;
            --success: #0f7b0f;
            --success-bg: #e6f4e6;
            --warning: #c4841d;
            --warning-bg: #fdf6e3;
            --error: #eb5757;
            --error-bg: #fce8e8;
            --purple: #6b5ce7;
            --purple-bg: #f3f0ff;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: ui-sans-serif, -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
            background: var(--bg-secondary);
            color: var(--text-primary);
            min-height: 100vh;
            line-height: 1.5;
            font-size: 14px;
        }

        .app {
            max-width: 900px;
            margin: 0 auto;
            padding: 32px 24px;
        }

        /* Header */
        .header {
            margin-bottom: 24px;
        }

        .header-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .header h1 {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.5px;
            color: var(--text-primary);
        }

        .version-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: var(--purple-bg);
            color: var(--purple);
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .header-sub {
            color: var(--text-secondary);
        }

        /* First Push Banner */
        .first-push-banner {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            color: white;
            display: none;
        }

        .first-push-banner.show {
            display: block;
        }

        .first-push-banner h2 {
            font-size: 20px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .first-push-banner p {
            opacity: 0.9;
            margin-bottom: 16px;
            line-height: 1.6;
        }

        .first-push-banner .steps {
            background: rgba(255,255,255,0.15);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }

        .first-push-banner .step {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 12px;
        }

        .first-push-banner .step:last-child {
            margin-bottom: 0;
        }

        .first-push-banner .step-num {
            background: rgba(255,255,255,0.25);
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 12px;
            flex-shrink: 0;
        }

        .first-push-banner .step-num.done {
            background: #4ade80;
        }

        .first-push-banner .step-text {
            flex: 1;
        }

        .first-push-banner .btn-first-push {
            background: white;
            color: #764ba2;
            border: none;
            padding: 14px 28px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.15s, box-shadow 0.15s;
        }

        .first-push-banner .btn-first-push:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }

        .first-push-banner .btn-first-push:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        /* Status Dashboard */
        .status-dashboard {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .status-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px;
        }

        .status-card.clickable {
            cursor: pointer;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .status-card.clickable:hover {
            border-color: var(--accent);
            box-shadow: 0 2px 8px rgba(35, 131, 226, 0.15);
        }

        .status-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .status-card-label {
            font-size: 12px;
            color: var(--text-tertiary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--text-tertiary);
        }

        .status-dot.ok { background: var(--success); }
        .status-dot.warning { background: var(--warning); }
        .status-dot.error { background: var(--error); }

        .status-card-value {
            font-size: 18px;
            font-weight: 600;
            color: var(--text-primary);
        }

        .status-card-sub {
            font-size: 12px;
            color: var(--text-tertiary);
            margin-top: 4px;
        }

        /* Sync Indicator */
        .sync-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 24px;
        }

        .sync-indicator.synced {
            border-color: var(--success);
            background: var(--success-bg);
        }

        .sync-indicator.ahead {
            border-color: var(--accent);
            background: var(--accent-light);
        }

        .sync-indicator.behind {
            border-color: var(--warning);
            background: var(--warning-bg);
        }

        .sync-indicator.diverged {
            border-color: var(--error);
            background: var(--error-bg);
        }

        .sync-indicator.no-remote {
            border-color: var(--purple);
            background: var(--purple-bg);
        }

        .sync-icon {
            font-size: 18px;
        }

        .sync-text {
            flex: 1;
            font-size: 13px;
        }

        .sync-text strong {
            font-weight: 600;
        }

        /* Card */
        .card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 16px;
        }

        .card-header {
            padding: 14px 18px;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-title {
            font-weight: 600;
            font-size: 15px;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-title-icon {
            font-size: 18px;
        }

        .card-hint {
            font-size: 13px;
            color: var(--text-tertiary);
        }

        .card-body {
            padding: 18px;
        }

        /* Button Grid */
        .btn-row {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn:hover {
            background: var(--bg-hover);
            border-color: var(--border);
        }

        .btn:active {
            transform: scale(0.98);
        }

        .btn-primary {
            background: var(--accent);
            border-color: var(--accent);
            color: white;
        }

        .btn-primary:hover {
            background: #1a6dbe;
            border-color: #1a6dbe;
        }

        .btn-success {
            background: var(--success);
            border-color: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0a6b0a;
            border-color: #0a6b0a;
        }

        .btn-purple {
            background: var(--purple);
            border-color: var(--purple);
            color: white;
        }

        .btn-purple:hover {
            background: #5a4ad6;
            border-color: #5a4ad6;
        }

        .btn-icon {
            font-size: 16px;
            line-height: 1;
        }

        .btn-desc {
            font-size: 12px;
            color: var(--text-tertiary);
            font-weight: 400;
        }

        .btn-primary .btn-desc,
        .btn-success .btn-desc,
        .btn-purple .btn-desc {
            color: rgba(255,255,255,0.8);
        }

        .btn-vertical {
            flex-direction: column;
            padding: 14px 20px;
            min-width: 90px;
        }

        .btn-vertical .btn-icon {
            font-size: 22px;
            margin-bottom: 2px;
        }

        .btn-lg {
            padding: 12px 20px;
            font-size: 15px;
        }

        /* Input Group */
        .input-group {
            display: flex;
            gap: 8px;
        }

        .input {
            flex: 1;
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 14px;
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-light);
        }

        .input::placeholder {
            color: var(--text-tertiary);
        }

        textarea.input {
            min-height: 80px;
            resize: vertical;
            font-family: inherit;
        }

        /* Changelog Section */
        .changelog-section {
            margin-top: 16px;
        }

        .changelog-explainer {
            background: var(--accent-light);
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 16px;
        }

        .changelog-explainer-title {
            font-weight: 600;
            font-size: 14px;
            color: var(--accent);
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .changelog-explainer-text {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .changelog-input-wrapper {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .changelog-type-select {
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 14px;
            cursor: pointer;
        }

        .pending-changes {
            background: var(--bg-secondary);
            border-radius: 6px;
            padding: 12px;
            margin-top: 12px;
        }

        .pending-changes-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .pending-changes-title {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
        }

        .pending-count {
            background: var(--accent);
            color: white;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 10px;
        }

        .change-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .change-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .change-type {
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 4px;
            font-weight: 500;
            flex-shrink: 0;
        }

        .change-type.feature { background: var(--accent-light); color: var(--accent); }
        .change-type.fix { background: var(--success-bg); color: var(--success); }
        .change-type.improve { background: var(--purple-bg); color: var(--purple); }
        .change-type.breaking { background: var(--error-bg); color: var(--error); }

        .change-text {
            flex: 1;
            font-size: 13px;
            color: var(--text-primary);
        }

        .change-remove {
            background: none;
            border: none;
            color: var(--text-tertiary);
            cursor: pointer;
            padding: 2px 6px;
            border-radius: 4px;
        }

        .change-remove:hover {
            background: var(--error-bg);
            color: var(--error);
        }

        /* Callout / Tips */
        .callout {
            display: flex;
            gap: 12px;
            padding: 14px 16px;
            background: var(--bg-secondary);
            border-radius: 8px;
            margin-top: 16px;
        }

        .callout-icon {
            font-size: 18px;
            line-height: 1.4;
        }

        .callout-content {
            flex: 1;
        }

        .callout-title {
            font-weight: 600;
            font-size: 13px;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .callout-text {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .callout-text code {
            background: var(--bg-tertiary);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 12px;
            font-family: ui-monospace, "SF Mono", monospace;
        }

        .callout.info { background: var(--accent-light); }
        .callout.success { background: var(--success-bg); }
        .callout.warning { background: var(--warning-bg); }

        /* Log */
        .log-card {
            background: var(--bg-primary);
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-top: 24px;
        }

        .log-header {
            padding: 12px 18px;
            border-bottom: 1px solid var(--border-light);
            font-weight: 600;
            font-size: 13px;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .log-body {
            padding: 14px 18px;
            max-height: 200px;
            overflow-y: auto;
            font-family: ui-monospace, "SF Mono", monospace;
            font-size: 12px;
            color: var(--text-secondary);
            background: var(--bg-secondary);
            border-radius: 0 0 8px 8px;
        }

        .log-entry {
            padding: 4px 0;
        }

        .log-time {
            color: var(--text-tertiary);
            margin-right: 8px;
        }

        .log-entry:last-child {
            color: var(--text-primary);
        }

        /* Commits History */
        .commits-list {
            max-height: 300px;
            overflow-y: auto;
        }

        .commit-item {
            display: flex;
            gap: 12px;
            padding: 12px 18px;
            border-bottom: 1px solid var(--border-light);
        }

        .commit-item:last-child {
            border-bottom: none;
        }

        .commit-hash {
            font-family: ui-monospace, "SF Mono", monospace;
            font-size: 12px;
            color: var(--accent);
            background: var(--accent-light);
            padding: 2px 8px;
            border-radius: 4px;
            flex-shrink: 0;
        }

        .commit-info {
            flex: 1;
            min-width: 0;
        }

        .commit-message {
            font-size: 14px;
            font-weight: 500;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .commit-meta {
            font-size: 12px;
            color: var(--text-tertiary);
            margin-top: 2px;
        }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            justify-content: center;
            align-items: flex-start;
            padding: 60px 20px;
            z-index: 1000;
            overflow-y: auto;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal {
            background: var(--bg-primary);
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            max-width: 600px;
            width: 100%;
            animation: modalIn 0.2s ease;
        }

        .modal.modal-lg {
            max-width: 800px;
        }

        @keyframes modalIn {
            from { opacity: 0; transform: translateY(-10px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 18px 22px;
            border-bottom: 1px solid var(--border);
        }

        .modal-title {
            font-size: 17px;
            font-weight: 600;
        }

        .modal-close {
            width: 30px;
            height: 30px;
            border: none;
            background: transparent;
            color: var(--text-secondary);
            cursor: pointer;
            border-radius: 6px;
            font-size: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
        }

        .modal-body {
            padding: 22px;
            max-height: 70vh;
            overflow-y: auto;
        }

        .modal-footer {
            padding: 16px 22px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        /* Tabs */
        .tabs {
            display: flex;
            gap: 4px;
            padding: 0 22px;
            border-bottom: 1px solid var(--border);
            background: var(--bg-secondary);
        }

        .tab {
            padding: 12px 16px;
            border: none;
            background: transparent;
            color: var(--text-secondary);
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            transition: all 0.15s ease;
        }

        .tab:hover {
            color: var(--text-primary);
        }

        .tab.active {
            color: var(--text-primary);
            border-bottom-color: var(--accent);
        }

        .tab-panel {
            display: none;
        }

        .tab-panel.active {
            display: block;
        }

        /* Form */
        .form-group {
            margin-bottom: 18px;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-primary);
            margin-bottom: 6px;
        }

        .form-hint {
            font-size: 12px;
            color: var(--text-tertiary);
            margin-top: 6px;
        }

        /* Key Box */
        .key-box {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 12px;
            font-family: ui-monospace, "SF Mono", monospace;
            font-size: 11px;
            word-break: break-all;
            color: var(--text-primary);
            line-height: 1.5;
        }

        /* Alert */
        .alert {
            display: flex;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 16px;
        }

        .alert-icon {
            font-size: 16px;
        }

        .alert-info {
            background: var(--accent-light);
            color: var(--accent);
        }

        .alert-success {
            background: var(--success-bg);
            color: var(--success);
        }

        .alert-warning {
            background: var(--warning-bg);
            color: var(--warning);
        }

        /* Branch List */
        .branch-list {
            max-height: 260px;
            overflow-y: auto;
        }

        .branch-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .branch-item:hover {
            background: var(--bg-hover);
        }

        .branch-item.current {
            border-color: var(--accent);
            background: var(--accent-light);
        }

        .branch-icon {
            color: var(--text-tertiary);
            font-size: 16px;
        }

        .branch-name {
            flex: 1;
            font-weight: 500;
        }

        .branch-badge {
            font-size: 11px;
            padding: 3px 10px;
            background: var(--bg-tertiary);
            border-radius: 12px;
            color: var(--text-secondary);
        }

        .branch-item.current .branch-badge {
            background: var(--accent);
            color: white;
        }

        /* Files Preview List */
        .files-preview-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .files-preview-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 16px;
            border-bottom: 1px solid var(--border-light);
            font-family: ui-monospace, "SF Mono", monospace;
            font-size: 13px;
        }

        .files-preview-item:last-child {
            border-bottom: none;
        }

        .files-preview-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .files-preview-status {
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            min-width: 50px;
            text-align: center;
        }

        .files-preview-status.new { background: var(--success-bg); color: var(--success); }
        .files-preview-status.mod { background: var(--warning-bg); color: var(--warning); }
        .files-preview-status.del { background: var(--error-bg); color: var(--error); }

        .files-preview-path {
            flex: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .files-summary {
            padding: 12px 16px;
            background: var(--bg-secondary);
            border-radius: 8px;
            margin: 16px;
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
        }

        .files-summary-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
        }

        .files-summary-item .count {
            font-weight: 600;
        }

        .files-summary-item.new { color: var(--success); }
        .files-summary-item.mod { color: var(--warning); }
        .files-summary-item.del { color: var(--error); }

        /* Select All */
        .select-all-row {
            padding: 10px 16px;
            background: var(--bg-tertiary);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 500;
        }

        .select-all-row input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        /* Loading */
        .loading-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(255, 255, 255, 0.85);
            justify-content: center;
            align-items: center;
            z-index: 2000;
        }

        .loading-overlay.active {
            display: flex;
        }

        .spinner {
            width: 32px;
            height: 32px;
            border: 3px solid var(--border);
            border-top-color: var(--accent);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-tertiary);
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .empty-state-text {
            font-size: 14px;
        }

        /* Responsive */
        @media (max-width: 640px) {
            .app {
                padding: 20px 16px;
            }

            .header h1 {
                font-size: 24px;
            }

            .status-dashboard {
                grid-template-columns: 1fr 1fr;
            }

            .btn-row {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }

            .btn-vertical {
                flex-direction: row;
                justify-content: flex-start;
                gap: 12px;
            }

            .btn-vertical .btn-icon {
                margin-bottom: 0;
            }

            .changelog-input-wrapper {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="app">
        <!-- Header -->
        <div class="header">
            <div class="header-top">
                <h1>Git Manager</h1>
                <div class="version-badge" id="versionBadge">
                    <span>v</span><span id="currentVersion">0.0.0</span>
                </div>
            </div>
            <p class="header-sub">Управление репозиторием FFideal</p>
        </div>

        <!-- First Push Banner (for new repos) -->
        <div class="first-push-banner" id="firstPushBanner">
            <h2>🚀 Первый залив на GitHub</h2>
            <p>Твой проект ещё не залит на GitHub. Выполни эти шаги:</p>

            <div class="steps">
                <div class="step">
                    <span class="step-num" id="step1">1</span>
                    <span class="step-text"><strong>SSH ключ</strong> — нужен для подключения. Зайди в Настройки и сгенерируй его.</span>
                </div>
                <div class="step">
                    <span class="step-num" id="step2">2</span>
                    <span class="step-text"><strong>Скопируй ключ на GitHub</strong> — зайди на github.com → Settings → SSH Keys → New SSH Key</span>
                </div>
                <div class="step">
                    <span class="step-num" id="step3">3</span>
                    <span class="step-text"><strong>Укажи Remote URL</strong> — в Настройках → Remote укажи адрес репозитория</span>
                </div>
                <div class="step">
                    <span class="step-num" id="step4">4</span>
                    <span class="step-text"><strong>Залей код!</strong> — нажми кнопку ниже</span>
                </div>
            </div>

            <button class="btn-first-push" id="btnFirstPush" onclick="doFirstPush()">
                🚀 Залить проект на GitHub
            </button>
        </div>

        <!-- Status Dashboard -->
        <div class="status-dashboard">
            <div class="status-card">
                <div class="status-card-header">
                    <span class="status-card-label">Ветка</span>
                    <span class="status-dot" id="branchDot"></span>
                </div>
                <div class="status-card-value" id="currentBranch">—</div>
            </div>
            <div class="status-card clickable" onclick="showFilesModal()">
                <div class="status-card-header">
                    <span class="status-card-label">Изменено файлов</span>
                    <span class="status-dot" id="changesDot"></span>
                </div>
                <div class="status-card-value" id="changesCount">0</div>
                <div class="status-card-sub" id="changesDetails">нажми чтобы посмотреть</div>
            </div>
            <div class="status-card">
                <div class="status-card-header">
                    <span class="status-card-label">Последний коммит</span>
                </div>
                <div class="status-card-value" id="lastCommitTime">—</div>
                <div class="status-card-sub" id="lastCommitMsg">—</div>
            </div>
            <div class="status-card">
                <div class="status-card-header">
                    <span class="status-card-label">GitHub</span>
                    <span class="status-dot" id="remoteDot"></span>
                </div>
                <div class="status-card-value" id="remoteStatus">—</div>
                <div class="status-card-sub" id="remoteSub">—</div>
            </div>
        </div>

        <!-- Sync Indicator -->
        <div class="sync-indicator" id="syncIndicator">
            <span class="sync-icon" id="syncIcon">⚡</span>
            <div class="sync-text" id="syncText">
                <strong>Проверка...</strong>
            </div>
            <button class="btn btn-primary" onclick="gitSync()" style="padding: 6px 14px;">Синхронизировать</button>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">
                    <span class="card-title-icon">⚡</span>
                    Быстрые действия
                </span>
            </div>
            <div class="card-body">
                <div class="btn-row">
                    <button class="btn btn-vertical" onclick="gitPull()">
                        <span class="btn-icon">↓</span>
                        <span>Pull</span>
                        <span class="btn-desc">Скачать</span>
                    </button>
                    <button class="btn btn-vertical btn-primary" onclick="gitPush()">
                        <span class="btn-icon">↑</span>
                        <span>Push</span>
                        <span class="btn-desc">Отправить</span>
                    </button>
                    <button class="btn btn-vertical" onclick="showFilesModal()">
                        <span class="btn-icon">📄</span>
                        <span>Файлы</span>
                        <span class="btn-desc">Посмотреть</span>
                    </button>
                    <button class="btn btn-vertical" onclick="showSettingsModal()">
                        <span class="btn-icon">⚙</span>
                        <span>Настройки</span>
                        <span class="btn-desc">SSH, Remote</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Commit & Changelog -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">
                    <span class="card-title-icon">💾</span>
                    Сохранить изменения
                </span>
                <span class="card-hint" id="pendingCount">0 записей</span>
            </div>
            <div class="card-body">
                <!-- Changelog Explainer -->
                <div class="changelog-explainer">
                    <div class="changelog-explainer-title">
                        📝 Что такое Changelog?
                    </div>
                    <div class="changelog-explainer-text">
                        <strong>Changelog</strong> — это журнал изменений. Каждый раз когда ты что-то меняешь в коде,
                        опиши что сделал. Это поможет потом вспомнить что было изменено и когда.<br><br>
                        <strong>Типы изменений:</strong><br>
                        • <span style="color: var(--accent);">Новое</span> — добавил новую функцию<br>
                        • <span style="color: var(--success);">Исправление</span> — починил баг<br>
                        • <span style="color: var(--purple);">Улучшение</span> — улучшил что-то существующее<br>
                        • <span style="color: var(--error);">Важное</span> — критические изменения
                    </div>
                </div>

                <!-- Changelog Input -->
                <div class="changelog-section">
                    <div class="changelog-input-wrapper">
                        <select class="changelog-type-select" id="changeType">
                            <option value="feature">✨ Новое</option>
                            <option value="fix">🐛 Исправление</option>
                            <option value="improve">💎 Улучшение</option>
                            <option value="breaking">💥 Важное</option>
                        </select>
                        <input type="text" class="input" id="changeDescription" placeholder="Опиши что изменил, например: Добавил кнопку выхода">
                        <button class="btn btn-primary" onclick="addChange()">Добавить</button>
                    </div>
                </div>

                <!-- Pending Changes -->
                <div class="pending-changes" id="pendingChanges" style="display: none;">
                    <div class="pending-changes-header">
                        <span class="pending-changes-title">Будет сохранено</span>
                        <span class="pending-count" id="pendingBadge">0</span>
                    </div>
                    <div id="pendingList"></div>
                </div>

                <!-- Commit Buttons -->
                <div style="margin-top: 16px; display: flex; gap: 8px; flex-wrap: wrap;">
                    <button class="btn btn-success btn-lg" onclick="showCommitModal()" style="flex: 1; min-width: 200px;">
                        <span class="btn-icon">✓</span>
                        Сохранить и отправить
                    </button>
                    <button class="btn btn-purple btn-lg" onclick="showReleaseModal()">
                        <span class="btn-icon">🏷</span>
                        Создать версию
                    </button>
                </div>

                <div class="callout" style="margin-top: 16px;">
                    <span class="callout-icon">💡</span>
                    <div class="callout-content">
                        <div class="callout-title">Как это работает</div>
                        <div class="callout-text">
                            1. Опиши что изменил через форму выше → нажми <code>Добавить</code><br>
                            2. Нажми <code>Сохранить и отправить</code> — появится окно где можно выбрать какие файлы отправить<br>
                            3. Когда накопится много изменений — создай <code>Версию</code> (например v1.0.0)
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Branches -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">
                    <span class="card-title-icon">🌿</span>
                    Ветки
                </span>
            </div>
            <div class="card-body">
                <div class="callout info" style="margin-bottom: 16px; margin-top: 0;">
                    <span class="callout-icon">💡</span>
                    <div class="callout-content">
                        <div class="callout-text">
                            <strong>Ветки</strong> — это разные версии кода. Можно делать изменения в отдельной ветке,
                            а потом объединить с основной. Так безопаснее экспериментировать.
                        </div>
                    </div>
                </div>
                <div class="btn-row">
                    <button class="btn" onclick="showSwitchBranch()">
                        <span class="btn-icon">⎇</span>
                        Переключить
                    </button>
                    <button class="btn" onclick="showCreateBranch()">
                        <span class="btn-icon">+</span>
                        Новая ветка
                    </button>
                    <button class="btn" onclick="showBranches()">
                        <span class="btn-icon">📋</span>
                        Все ветки
                    </button>
                </div>
            </div>
        </div>

        <!-- History -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">
                    <span class="card-title-icon">📜</span>
                    История коммитов
                </span>
                <button class="btn" onclick="loadCommits()" style="padding: 4px 10px; font-size: 12px;">Обновить</button>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="commits-list" id="commitsList">
                    <div class="empty-state">
                        <div class="empty-state-icon">📭</div>
                        <div class="empty-state-text">Нажми "Обновить" для загрузки истории</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Log -->
        <div class="log-card">
            <div class="log-header">
                <span>Консоль</span>
                <button class="btn" onclick="clearLog()" style="padding: 4px 10px; font-size: 11px;">Очистить</button>
            </div>
            <div class="log-body" id="log">
                <div class="log-entry"><span class="log-time">—</span> Готов к работе</div>
            </div>
        </div>
    </div>

    <!-- Loading -->
    <div class="loading-overlay" id="loading">
        <div class="spinner"></div>
    </div>

    <!-- Files Modal -->
    <div class="modal-overlay" id="filesModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <span class="modal-title">📄 Изменённые файлы</span>
                <button class="modal-close" onclick="closeModal('filesModal')">×</button>
            </div>
            <div class="modal-body" style="padding: 0;">
                <div class="callout info" style="margin: 16px; margin-bottom: 0;">
                    <span class="callout-icon">ℹ️</span>
                    <div class="callout-content">
                        <div class="callout-text">
                            Эти файлы были изменены с момента последнего коммита.
                            <strong>NEW</strong> = новый файл, <strong>MOD</strong> = изменённый, <strong>DEL</strong> = удалённый.
                        </div>
                    </div>
                </div>
                <div class="files-summary" id="filesSummary">
                    <div class="files-summary-item new">
                        <span class="count" id="filesNewCount">0</span> новых
                    </div>
                    <div class="files-summary-item mod">
                        <span class="count" id="filesModCount">0</span> изменённых
                    </div>
                    <div class="files-summary-item del">
                        <span class="count" id="filesDelCount">0</span> удалённых
                    </div>
                </div>
                <div class="files-preview-list" id="filesPreviewList">
                    <div class="empty-state">
                        <div class="empty-state-icon">✓</div>
                        <div class="empty-state-text">Нет изменённых файлов</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn" onclick="closeModal('filesModal')">Закрыть</button>
            </div>
        </div>
    </div>

    <!-- Commit Modal -->
    <div class="modal-overlay" id="commitModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <span class="modal-title">💾 Сохранить изменения</span>
                <button class="modal-close" onclick="closeModal('commitModal')">×</button>
            </div>
            <div class="modal-body" style="padding: 0;">
                <div class="callout info" style="margin: 16px; margin-bottom: 0;">
                    <span class="callout-icon">💡</span>
                    <div class="callout-content">
                        <div class="callout-text">
                            Выбери какие файлы отправить на GitHub. По умолчанию выбраны все.
                            Сними галочки с файлов которые не хочешь отправлять.
                        </div>
                    </div>
                </div>

                <div class="files-summary" id="commitFilesSummary">
                    <div class="files-summary-item new">
                        <span class="count" id="commitNewCount">0</span> новых
                    </div>
                    <div class="files-summary-item mod">
                        <span class="count" id="commitModCount">0</span> изменённых
                    </div>
                    <div class="files-summary-item del">
                        <span class="count" id="commitDelCount">0</span> удалённых
                    </div>
                </div>

                <div class="select-all-row">
                    <input type="checkbox" id="selectAllFiles" checked onchange="toggleAllFiles()">
                    <label for="selectAllFiles">Выбрать все файлы</label>
                </div>

                <div class="files-preview-list" id="commitFilesList" style="max-height: 300px;">
                </div>

                <div style="padding: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Сообщение коммита</label>
                        <textarea class="input" id="commitMessage" placeholder="Что было изменено..." rows="3"></textarea>
                        <p class="form-hint">Это сообщение будет видно в истории коммитов на GitHub</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn" onclick="closeModal('commitModal')">Отмена</button>
                <button class="btn btn-success" onclick="doCommitAndPush()">
                    <span class="btn-icon">✓</span>
                    Сохранить и отправить
                </button>
            </div>
        </div>
    </div>

    <!-- Settings Modal -->
    <div class="modal-overlay" id="settingsModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title">⚙ Настройки</span>
                <button class="modal-close" onclick="closeModal('settingsModal')">×</button>
            </div>

            <div class="tabs">
                <button class="tab active" onclick="switchTab('ssh')">SSH ключ</button>
                <button class="tab" onclick="switchTab('remote')">Remote</button>
                <button class="tab" onclick="switchTab('init')">Инициализация</button>
                <button class="tab" onclick="switchTab('user')">Пользователь</button>
            </div>

            <div class="modal-body">
                <!-- SSH Tab -->
                <div class="tab-panel active" id="tab-ssh">
                    <div id="sshKeyStatus"></div>

                    <div class="callout info" style="margin-bottom: 16px;">
                        <span class="callout-icon">🔑</span>
                        <div class="callout-content">
                            <div class="callout-title">Что такое SSH ключ?</div>
                            <div class="callout-text">
                                SSH ключ — это как пароль, но безопаснее. Он позволяет твоему компьютеру
                                подключаться к GitHub без ввода пароля каждый раз.<br><br>
                                <strong>Как настроить:</strong><br>
                                1. Нажми "Сгенерировать ключ"<br>
                                2. Нажми "Показать ключ" и скопируй его<br>
                                3. Зайди на <a href="https://github.com/settings/keys" target="_blank" style="color: var(--accent);">github.com/settings/keys</a><br>
                                4. Нажми "New SSH Key" и вставь ключ
                            </div>
                        </div>
                    </div>

                    <div class="btn-row" style="margin-bottom: 16px;">
                        <button class="btn btn-primary" onclick="generateSSHKey()">Сгенерировать ключ</button>
                        <button class="btn" onclick="showSSHKey()">Показать ключ</button>
                    </div>

                    <div id="sshKeyDisplay" style="display: none;">
                        <div class="form-group">
                            <label class="form-label">Публичный ключ (скопируй это на GitHub)</label>
                            <div class="key-box" id="sshPublicKey"></div>
                        </div>

                        <button class="btn btn-primary" onclick="copySSHKey()" style="width: 100%;">
                            📋 Скопировать ключ
                        </button>
                    </div>
                </div>

                <!-- Remote Tab -->
                <div class="tab-panel" id="tab-remote">
                    <div class="callout info" style="margin-bottom: 16px;">
                        <span class="callout-icon">🔗</span>
                        <div class="callout-content">
                            <div class="callout-title">Что такое Remote?</div>
                            <div class="callout-text">
                                Remote — это адрес твоего репозитория на GitHub.
                                Он нужен чтобы Git знал куда отправлять код.<br><br>
                                <strong>Где взять адрес:</strong><br>
                                1. Зайди на свой репозиторий на GitHub<br>
                                2. Нажми зелёную кнопку "Code"<br>
                                3. Выбери вкладку "SSH"<br>
                                4. Скопируй адрес (начинается с git@github.com:...)
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Текущий Remote</label>
                        <div class="key-box" id="currentRemote">Не настроен</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Новый URL</label>
                        <input type="text" class="input" id="remoteUrl" placeholder="git@github.com:username/repo.git">
                        <p class="form-hint">Формат: git@github.com:твой-логин/название-репозитория.git</p>
                    </div>

                    <div class="btn-row">
                        <button class="btn btn-primary" onclick="setRemote()">Сохранить</button>
                        <button class="btn" onclick="getRemote()">Обновить</button>
                    </div>
                </div>

                <!-- Init Tab -->
                <div class="tab-panel" id="tab-init">
                    <div id="initStatus" style="margin-bottom: 16px;"></div>

                    <div class="callout warning" style="margin-bottom: 16px;">
                        <span class="callout-icon">⚠️</span>
                        <div class="callout-content">
                            <div class="callout-text">
                                Эти кнопки нужны только для нового репозитория, который ещё не был настроен.
                                Если Git уже работает — не трогай эти настройки.
                            </div>
                        </div>
                    </div>

                    <div class="btn-row" style="margin-bottom: 12px;">
                        <button class="btn" onclick="gitInit()">git init</button>
                        <button class="btn" onclick="createMainBranches()">Создать main + dev</button>
                    </div>

                    <div class="btn-row">
                        <button class="btn btn-primary" onclick="firstPush()">Первый Push</button>
                        <button class="btn" onclick="checkConnection()">Тест соединения</button>
                    </div>
                </div>

                <!-- User Tab -->
                <div class="tab-panel" id="tab-user">
                    <div class="callout info" style="margin-bottom: 16px;">
                        <span class="callout-icon">👤</span>
                        <div class="callout-content">
                            <div class="callout-text">
                                Эти данные будут отображаться в истории коммитов на GitHub.
                                Укажи своё имя и email.
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Имя</label>
                        <input type="text" class="input" id="gitUserName" placeholder="Твоё имя">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="text" class="input" id="gitUserEmail" placeholder="email@example.com">
                    </div>

                    <div class="btn-row">
                        <button class="btn btn-primary" onclick="setGitUser()">Сохранить</button>
                        <button class="btn" onclick="getGitUser()">Загрузить</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Branch Modal -->
    <div class="modal-overlay" id="createBranchModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title">🌿 Новая ветка</span>
                <button class="modal-close" onclick="closeModal('createBranchModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="callout info" style="margin-bottom: 16px;">
                    <span class="callout-icon">💡</span>
                    <div class="callout-content">
                        <div class="callout-text">
                            Создай отдельную ветку для новой задачи. Так ты сможешь работать
                            над ней не ломая основной код.
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Название</label>
                    <input type="text" class="input" id="newBranchName" placeholder="feature/название-задачи">
                    <p class="form-hint">Примеры: feature/new-login, fix/button-bug, update/design</p>
                </div>
                <div class="btn-row">
                    <button class="btn" onclick="closeModal('createBranchModal')">Отмена</button>
                    <button class="btn btn-primary" onclick="createBranch()">Создать</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Switch Branch Modal -->
    <div class="modal-overlay" id="switchBranchModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title">⎇ Переключить ветку</span>
                <button class="modal-close" onclick="closeModal('switchBranchModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="branch-list" id="branchList"></div>
            </div>
        </div>
    </div>

    <!-- Release Modal -->
    <div class="modal-overlay" id="releaseModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title">🏷 Создать версию</span>
                <button class="modal-close" onclick="closeModal('releaseModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="callout info" style="margin-bottom: 16px;">
                    <span class="callout-icon">📦</span>
                    <div class="callout-content">
                        <div class="callout-title">Что такое версия?</div>
                        <div class="callout-text">
                            Версия — это метка в истории проекта. Формат: <strong>X.Y.Z</strong><br><br>
                            • <strong>Major (X)</strong> — большие изменения, полная переделка<br>
                            • <strong>Minor (Y)</strong> — новые функции<br>
                            • <strong>Patch (Z)</strong> — мелкие исправления<br><br>
                            Например: 1.0.0 → 1.1.0 (добавили функцию) → 1.1.1 (исправили баг)
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Текущая версия: <strong id="releaseCurrentVersion">0.0.0</strong></label>
                </div>

                <div class="form-group">
                    <label class="form-label">Какую версию создать?</label>
                    <div class="btn-row">
                        <button class="btn" onclick="selectBumpType('patch')" id="bumpPatch">
                            Patch<br><small id="patchPreview">→ 0.0.1</small>
                        </button>
                        <button class="btn" onclick="selectBumpType('minor')" id="bumpMinor">
                            Minor<br><small id="minorPreview">→ 0.1.0</small>
                        </button>
                        <button class="btn" onclick="selectBumpType('major')" id="bumpMajor">
                            Major<br><small id="majorPreview">→ 1.0.0</small>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Описание версии (не обязательно)</label>
                    <textarea class="input" id="releaseDescription" placeholder="Что в этой версии нового..."></textarea>
                </div>

                <div class="pending-changes" id="releaseChanges">
                    <div class="pending-changes-header">
                        <span class="pending-changes-title">Изменения в версии</span>
                    </div>
                    <div id="releaseChangesList"></div>
                </div>

                <div class="btn-row" style="margin-top: 16px;">
                    <button class="btn" onclick="closeModal('releaseModal')">Отмена</button>
                    <button class="btn btn-purple" onclick="createRelease()">Создать версию</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let changelog = { version: '0.0.0', pending: [], releases: [] };
        let selectedBumpType = 'patch';
        let allFiles = [];
        let selectedFiles = new Set();
        let hasRemote = false;
        let hasCommits = false;

        function showLoading() {
            document.getElementById('loading').classList.add('active');
        }

        function hideLoading() {
            document.getElementById('loading').classList.remove('active');
        }

        function log(message) {
            const logEl = document.getElementById('log');
            const time = new Date().toLocaleTimeString('ru-RU', {hour: '2-digit', minute: '2-digit', second: '2-digit'});
            logEl.innerHTML += `<div class="log-entry"><span class="log-time">${time}</span> ${message}</div>`;
            logEl.scrollTop = logEl.scrollHeight;
        }

        function clearLog() {
            document.getElementById('log').innerHTML = '<div class="log-entry"><span class="log-time">—</span> Консоль очищена</div>';
        }

        async function api(action, data = {}) {
            showLoading();
            try {
                const response = await fetch('/api/' + action, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data)
                });
                const result = await response.json();
                if (result.output && action !== 'changes-count' && action !== 'sync-status' && action !== 'all-files') {
                    log(result.output);
                }
                return result;
            } catch (e) {
                log('Ошибка: ' + e.message);
                return { success: false, output: e.message };
            } finally {
                hideLoading();
            }
        }

        // === First Push Banner ===
        function updateFirstPushBanner() {
            const banner = document.getElementById('firstPushBanner');
            const btn = document.getElementById('btnFirstPush');

            // Show banner only if no commits and has remote
            if (!hasCommits) {
                banner.classList.add('show');
                btn.disabled = !hasRemote;
            } else {
                banner.classList.remove('show');
            }
        }

        async function doFirstPush() {
            log('🚀 Начинаю первый залив на GitHub...');

            // Add all files
            log('📦 Добавляю все файлы...');
            await api('add-all');

            // Create first commit
            log('💾 Создаю первый коммит...');
            const commitResult = await api('commit', { message: '🚀 Первый коммит - инициализация проекта' });

            if (!commitResult.success) {
                alert('Ошибка при создании коммита: ' + commitResult.output);
                return;
            }

            // Push
            log('↑ Отправляю на GitHub...');
            const pushResult = await api('first-push');

            if (pushResult.success) {
                alert('✅ Проект успешно залит на GitHub!');
                await refreshAll();
            } else {
                alert('Ошибка при отправке: ' + pushResult.output + '\\n\\nПроверь SSH ключ и Remote URL.');
            }
        }

        // === Changelog ===
        async function loadChangelog() {
            const result = await api('get-changelog');
            if (result.success) {
                changelog = result.changelog;
                updateChangelogUI();
            }
        }

        function updateChangelogUI() {
            document.getElementById('currentVersion').textContent = changelog.version;
            document.getElementById('pendingCount').textContent = `${changelog.pending.length} записей`;
            document.getElementById('pendingBadge').textContent = changelog.pending.length;

            const pendingContainer = document.getElementById('pendingChanges');
            const pendingList = document.getElementById('pendingList');

            if (changelog.pending.length > 0) {
                pendingContainer.style.display = 'block';
                pendingList.innerHTML = changelog.pending.map((item, idx) => `
                    <div class="change-item">
                        <span class="change-type ${item.type}">${getTypeLabel(item.type)}</span>
                        <span class="change-text">${item.text}</span>
                        <button class="change-remove" onclick="removeChange(${idx})">✕</button>
                    </div>
                `).join('');
            } else {
                pendingContainer.style.display = 'none';
            }

            // Update release modal
            document.getElementById('releaseCurrentVersion').textContent = changelog.version;
            updateVersionPreviews();
            document.getElementById('releaseChangesList').innerHTML = changelog.pending.length > 0
                ? changelog.pending.map(item => `
                    <div class="change-item">
                        <span class="change-type ${item.type}">${getTypeLabel(item.type)}</span>
                        <span class="change-text">${item.text}</span>
                    </div>
                `).join('')
                : '<div style="color: var(--text-tertiary); font-size: 13px; padding: 8px 0;">Сначала добавь записи в changelog</div>';
        }

        function getTypeLabel(type) {
            const labels = {
                'feature': '✨ Новое',
                'fix': '🐛 Фикс',
                'improve': '💎 Улучшение',
                'breaking': '💥 Важное'
            };
            return labels[type] || type;
        }

        async function addChange() {
            const type = document.getElementById('changeType').value;
            const text = document.getElementById('changeDescription').value.trim();

            if (!text) {
                alert('Опиши что изменил');
                return;
            }

            const result = await api('add-change', { type, text });
            if (result.success) {
                document.getElementById('changeDescription').value = '';
                await loadChangelog();
            }
        }

        async function removeChange(idx) {
            await api('remove-change', { index: idx });
            await loadChangelog();
        }

        // === Version ===
        function updateVersionPreviews() {
            const v = changelog.version.split('.').map(Number);
            document.getElementById('patchPreview').textContent = `→ ${v[0]}.${v[1]}.${v[2] + 1}`;
            document.getElementById('minorPreview').textContent = `→ ${v[0]}.${v[1] + 1}.0`;
            document.getElementById('majorPreview').textContent = `→ ${v[0] + 1}.0.0`;
        }

        function selectBumpType(type) {
            selectedBumpType = type;
            document.querySelectorAll('#bumpPatch, #bumpMinor, #bumpMajor').forEach(btn => {
                btn.classList.remove('btn-primary');
            });
            document.getElementById('bump' + type.charAt(0).toUpperCase() + type.slice(1)).classList.add('btn-primary');
        }

        function showReleaseModal() {
            updateChangelogUI();
            selectBumpType('patch');
            document.getElementById('releaseModal').classList.add('active');
        }

        async function createRelease() {
            const description = document.getElementById('releaseDescription').value.trim();

            if (changelog.pending.length === 0) {
                alert('Сначала добавь хотя бы одну запись в changelog');
                return;
            }

            const result = await api('create-release', {
                bumpType: selectedBumpType,
                description
            });

            if (result.success) {
                alert(`✅ Версия v${result.newVersion} создана!`);
                closeModal('releaseModal');
                document.getElementById('releaseDescription').value = '';
                await loadChangelog();
                await refreshAll();
            }
        }

        // === Files ===
        async function loadFiles() {
            const result = await api('all-files');
            if (result.success) {
                allFiles = result.files || [];
                selectedFiles = new Set(allFiles.map(f => f.name));
            }
            return allFiles;
        }

        function showFilesModal() {
            loadFiles().then(() => {
                renderFilesModal();
                document.getElementById('filesModal').classList.add('active');
            });
        }

        function renderFilesModal() {
            const newCount = allFiles.filter(f => f.status === 'A' || f.status === '??' || f.status === '??').length;
            const modCount = allFiles.filter(f => f.status === 'M' || f.status === 'MM' || f.status === ' M').length;
            const delCount = allFiles.filter(f => f.status === 'D' || f.status === ' D').length;

            document.getElementById('filesNewCount').textContent = newCount;
            document.getElementById('filesModCount').textContent = modCount;
            document.getElementById('filesDelCount').textContent = delCount;

            const list = document.getElementById('filesPreviewList');
            if (allFiles.length === 0) {
                list.innerHTML = `
                    <div class="empty-state">
                        <div class="empty-state-icon">✓</div>
                        <div class="empty-state-text">Нет изменённых файлов — всё чисто!</div>
                    </div>
                `;
            } else {
                list.innerHTML = allFiles.map(f => {
                    const status = f.status.trim();
                    const isNew = status === 'A' || status === '??';
                    const isDel = status === 'D';
                    const statusClass = isNew ? 'new' : isDel ? 'del' : 'mod';
                    const statusText = isNew ? 'NEW' : isDel ? 'DEL' : 'MOD';
                    return `
                        <div class="files-preview-item">
                            <span class="files-preview-status ${statusClass}">${statusText}</span>
                            <span class="files-preview-path">${f.name}</span>
                        </div>
                    `;
                }).join('');
            }
        }

        // === Commit Modal ===
        async function showCommitModal() {
            await loadFiles();

            const newCount = allFiles.filter(f => f.status === 'A' || f.status === '??' || f.status === '??').length;
            const modCount = allFiles.filter(f => f.status === 'M' || f.status === 'MM' || f.status === ' M').length;
            const delCount = allFiles.filter(f => f.status === 'D' || f.status === ' D').length;

            document.getElementById('commitNewCount').textContent = newCount;
            document.getElementById('commitModCount').textContent = modCount;
            document.getElementById('commitDelCount').textContent = delCount;

            // Build commit message from changelog
            let message = '';
            if (changelog.pending.length > 0) {
                const groups = {};
                changelog.pending.forEach(item => {
                    if (!groups[item.type]) groups[item.type] = [];
                    groups[item.type].push(item.text);
                });

                const parts = [];
                if (groups.feature) parts.push('✨ ' + groups.feature.join(', '));
                if (groups.fix) parts.push('🐛 ' + groups.fix.join(', '));
                if (groups.improve) parts.push('💎 ' + groups.improve.join(', '));
                if (groups.breaking) parts.push('💥 ' + groups.breaking.join(', '));

                message = parts.join('\\n');
            }
            document.getElementById('commitMessage').value = message || 'Обновление';

            // Select all by default
            selectedFiles = new Set(allFiles.map(f => f.name));
            document.getElementById('selectAllFiles').checked = true;

            const list = document.getElementById('commitFilesList');
            if (allFiles.length === 0) {
                list.innerHTML = `
                    <div class="empty-state">
                        <div class="empty-state-icon">✓</div>
                        <div class="empty-state-text">Нет изменённых файлов</div>
                    </div>
                `;
            } else {
                list.innerHTML = allFiles.map(f => {
                    const status = f.status.trim();
                    const isNew = status === 'A' || status === '??';
                    const isDel = status === 'D';
                    const statusClass = isNew ? 'new' : isDel ? 'del' : 'mod';
                    const statusText = isNew ? 'NEW' : isDel ? 'DEL' : 'MOD';
                    const escapedName = f.name.replace(/'/g, "\\'");
                    return `
                        <div class="files-preview-item">
                            <input type="checkbox" checked data-file="${escapedName}" onchange="toggleFile('${escapedName}')">
                            <span class="files-preview-status ${statusClass}">${statusText}</span>
                            <span class="files-preview-path">${f.name}</span>
                        </div>
                    `;
                }).join('');
            }

            document.getElementById('commitModal').classList.add('active');
        }

        function toggleFile(name) {
            if (selectedFiles.has(name)) {
                selectedFiles.delete(name);
            } else {
                selectedFiles.add(name);
            }
            updateSelectAllCheckbox();
        }

        function toggleAllFiles() {
            const checked = document.getElementById('selectAllFiles').checked;
            if (checked) {
                selectedFiles = new Set(allFiles.map(f => f.name));
            } else {
                selectedFiles.clear();
            }
            document.querySelectorAll('#commitFilesList input[type="checkbox"]').forEach(cb => {
                cb.checked = checked;
            });
        }

        function updateSelectAllCheckbox() {
            const selectAll = document.getElementById('selectAllFiles');
            selectAll.checked = selectedFiles.size === allFiles.length;
        }

        async function doCommitAndPush() {
            if (selectedFiles.size === 0) {
                alert('Выбери хотя бы один файл');
                return;
            }

            const message = document.getElementById('commitMessage').value.trim() || 'Обновление';

            log('📦 Добавляю выбранные файлы...');

            // Add selected files
            for (const file of selectedFiles) {
                await api('add-file', { file });
            }

            log('💾 Создаю коммит: ' + message);
            const commitResult = await api('commit', { message });

            if (commitResult.success) {
                log('↑ Отправляю на GitHub...');
                const pushResult = await api('push');

                if (pushResult.success) {
                    alert('✅ Изменения сохранены и отправлены!');
                } else {
                    alert('✅ Коммит создан, но push не удался. Попробуй нажать Push вручную.');
                }
                closeModal('commitModal');
            } else {
                alert('Ошибка при создании коммита: ' + commitResult.output);
            }

            await refreshAll();
        }

        // === Status ===
        async function refreshAll() {
            await Promise.all([
                refreshBranch(),
                refreshChanges(),
                refreshLastCommit(),
                refreshSyncStatus(),
                loadChangelog()
            ]);
            updateFirstPushBanner();
        }

        async function refreshBranch() {
            const result = await api('branch');
            const el = document.getElementById('currentBranch');
            const dot = document.getElementById('branchDot');
            if (result.success && result.output) {
                el.textContent = result.output;
                dot.className = 'status-dot ok';
            } else {
                el.textContent = 'нет';
                dot.className = 'status-dot warning';
            }
        }

        async function refreshChanges() {
            const result = await api('changes-count');
            const countEl = document.getElementById('changesCount');
            const detailsEl = document.getElementById('changesDetails');
            const dot = document.getElementById('changesDot');

            if (result.success) {
                const total = result.total || 0;
                countEl.textContent = total;

                if (total > 0) {
                    dot.className = 'status-dot warning';
                    detailsEl.textContent = 'нажми чтобы посмотреть →';
                } else {
                    dot.className = 'status-dot ok';
                    detailsEl.textContent = 'нет изменений';
                }
            }
        }

        async function refreshLastCommit() {
            const result = await api('last-commit');
            const timeEl = document.getElementById('lastCommitTime');
            const msgEl = document.getElementById('lastCommitMsg');

            if (result.success && result.time) {
                hasCommits = true;
                timeEl.textContent = result.time;
                msgEl.textContent = result.message || '—';
            } else {
                hasCommits = false;
                timeEl.textContent = '—';
                msgEl.textContent = 'нет коммитов';
            }
        }

        async function refreshSyncStatus() {
            const result = await api('sync-status');
            const indicator = document.getElementById('syncIndicator');
            const icon = document.getElementById('syncIcon');
            const text = document.getElementById('syncText');
            const remoteDot = document.getElementById('remoteDot');
            const remoteStatus = document.getElementById('remoteStatus');
            const remoteSub = document.getElementById('remoteSub');

            indicator.className = 'sync-indicator';
            hasRemote = result.hasRemote;

            if (!result.hasRemote) {
                icon.textContent = '⚠️';
                text.innerHTML = '<strong>Remote не настроен</strong> — открой Настройки → Remote и укажи адрес';
                indicator.classList.add('no-remote');
                remoteDot.className = 'status-dot warning';
                remoteStatus.textContent = 'Нет';
                remoteSub.textContent = 'не настроен';
                return;
            }

            remoteDot.className = 'status-dot ok';
            remoteStatus.textContent = 'OK';
            remoteSub.textContent = result.remoteName || 'origin';

            if (result.ahead === 0 && result.behind === 0) {
                icon.textContent = '✓';
                text.innerHTML = '<strong>Синхронизировано</strong> — всё в порядке';
                indicator.classList.add('synced');
            } else if (result.ahead > 0 && result.behind === 0) {
                icon.textContent = '↑';
                text.innerHTML = `<strong>${result.ahead} к отправке</strong> — нажми Push`;
                indicator.classList.add('ahead');
            } else if (result.behind > 0 && result.ahead === 0) {
                icon.textContent = '↓';
                text.innerHTML = `<strong>${result.behind} к скачиванию</strong> — нажми Pull`;
                indicator.classList.add('behind');
            } else {
                icon.textContent = '⇅';
                text.innerHTML = `<strong>Расхождение:</strong> ${result.ahead} к отправке, ${result.behind} к скачиванию`;
                indicator.classList.add('diverged');
            }
        }

        // === Git Operations ===
        async function gitPull() {
            log('↓ Скачиваю изменения...');
            const result = await api('pull');
            if (result.success) {
                alert('✅ Изменения скачаны!');
            }
            await refreshAll();
        }

        async function gitPush() {
            log('↑ Отправляю изменения...');
            const result = await api('push');
            if (result.success) {
                alert('✅ Изменения отправлены!');
            }
            await refreshAll();
        }

        async function gitSync() {
            await gitPull();
            await gitPush();
        }

        async function loadCommits() {
            const result = await api('commits-history');
            const container = document.getElementById('commitsList');

            if (result.success && result.commits && result.commits.length > 0) {
                container.innerHTML = result.commits.map(c => `
                    <div class="commit-item">
                        <span class="commit-hash">${c.hash}</span>
                        <div class="commit-info">
                            <div class="commit-message">${c.message}</div>
                            <div class="commit-meta">${c.author} • ${c.date}</div>
                        </div>
                    </div>
                `).join('');
            } else {
                container.innerHTML = `
                    <div class="empty-state">
                        <div class="empty-state-icon">📭</div>
                        <div class="empty-state-text">История пуста — сделай первый коммит!</div>
                    </div>
                `;
            }
        }

        // === Modals ===
        function showSettingsModal() {
            document.getElementById('settingsModal').classList.add('active');
            refreshSettingsData();
        }

        async function refreshSettingsData() {
            const sshResult = await api('check-ssh');
            const sshStatusEl = document.getElementById('sshKeyStatus');
            if (sshResult.exists) {
                sshStatusEl.innerHTML = '<div class="alert alert-success"><span class="alert-icon">✓</span> SSH ключ найден</div>';
            } else {
                sshStatusEl.innerHTML = '<div class="alert alert-warning"><span class="alert-icon">!</span> SSH ключ не найден — нужно сгенерировать</div>';
            }

            const remoteResult = await api('get-remote');
            document.getElementById('currentRemote').textContent = remoteResult.output || 'Не настроен';

            getGitUser();

            const initResult = await api('check-git');
            const initStatusEl = document.getElementById('initStatus');
            if (initResult.initialized) {
                initStatusEl.innerHTML = '<div class="alert alert-success"><span class="alert-icon">✓</span> Git инициализирован</div>';
            } else {
                initStatusEl.innerHTML = '<div class="alert alert-warning"><span class="alert-icon">!</span> Git не инициализирован</div>';
            }
        }

        function switchTab(tabId) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-panel').forEach(t => t.classList.remove('active'));
            document.querySelector(`[onclick="switchTab('${tabId}')"]`).classList.add('active');
            document.getElementById('tab-' + tabId).classList.add('active');
        }

        // === SSH ===
        async function generateSSHKey() {
            if (!confirm('Сгенерировать новый SSH ключ?')) return;
            log('🔐 Генерирую SSH ключ...');
            const result = await api('generate-ssh');
            if (result.success) {
                alert('✅ SSH ключ создан! Теперь скопируй его на GitHub.');
                showSSHKey();
                refreshSettingsData();
            } else {
                alert('Ошибка: ' + result.output);
            }
        }

        async function showSSHKey() {
            const result = await api('get-ssh-key');
            if (result.success && result.key) {
                document.getElementById('sshPublicKey').textContent = result.key;
                document.getElementById('sshKeyDisplay').style.display = 'block';
            } else {
                alert('SSH ключ не найден. Сначала сгенерируй его.');
            }
        }

        function copySSHKey() {
            const key = document.getElementById('sshPublicKey').textContent;
            navigator.clipboard.writeText(key).then(() => alert('✅ Скопировано! Теперь вставь на GitHub.'));
        }

        // === Remote ===
        async function setRemote() {
            const url = document.getElementById('remoteUrl').value.trim();
            if (!url) {
                alert('Введи URL');
                return;
            }
            const result = await api('set-remote', { url });
            if (result.success) {
                alert('✅ Remote установлен!');
                refreshSettingsData();
                refreshAll();
            }
        }

        async function getRemote() {
            const result = await api('get-remote');
            document.getElementById('currentRemote').textContent = result.output || 'Не настроен';
            if (result.output) {
                document.getElementById('remoteUrl').value = result.output;
            }
        }

        // === Init ===
        async function gitInit() {
            const result = await api('init');
            if (result.success) {
                alert('✅ Git инициализирован!');
                refreshAll();
                refreshSettingsData();
            }
        }

        async function createMainBranches() {
            const result = await api('create-main-branches');
            if (result.success) {
                alert('✅ Ветки созданы!');
                refreshAll();
            }
        }

        async function firstPush() {
            const result = await api('first-push');
            if (result.success) {
                alert('✅ Код отправлен на GitHub!');
                refreshAll();
            } else {
                alert('Ошибка: ' + result.output);
            }
        }

        async function checkConnection() {
            log('🔌 Проверяю соединение с GitHub...');
            const result = await api('test-connection');
            if (result.success) {
                alert('✅ Соединение работает!');
            } else {
                alert('❌ Ошибка соединения. Проверь SSH ключ.');
            }
        }

        // === User ===
        async function setGitUser() {
            const name = document.getElementById('gitUserName').value.trim();
            const email = document.getElementById('gitUserEmail').value.trim();
            if (!name || !email) {
                alert('Заполни имя и email');
                return;
            }
            const result = await api('set-user', { name, email });
            if (result.success) alert('✅ Сохранено!');
        }

        async function getGitUser() {
            const result = await api('get-user');
            if (result.name) document.getElementById('gitUserName').value = result.name;
            if (result.email) document.getElementById('gitUserEmail').value = result.email;
        }

        // === Branches ===
        function showCreateBranch() {
            document.getElementById('createBranchModal').classList.add('active');
            document.getElementById('newBranchName').focus();
        }

        async function createBranch() {
            const name = document.getElementById('newBranchName').value.trim().replace(/ /g, '-');
            if (!name) {
                alert('Введи название');
                return;
            }
            const result = await api('create-branch', { name });
            if (result.success) {
                alert('✅ Ветка создана!');
                closeModal('createBranchModal');
                document.getElementById('newBranchName').value = '';
                refreshAll();
            }
        }

        async function showSwitchBranch() {
            const result = await api('branches-list');
            if (result.success) {
                const branches = result.branches || [];
                const current = result.current || '';
                document.getElementById('branchList').innerHTML = branches.map(b =>
                    `<div class="branch-item ${b === current ? 'current' : ''}" onclick="switchToBranch('${b}')">
                        <span class="branch-icon">⎇</span>
                        <span class="branch-name">${b}</span>
                        ${b === current ? '<span class="branch-badge">текущая</span>' : ''}
                    </div>`
                ).join('');
                document.getElementById('switchBranchModal').classList.add('active');
            }
        }

        async function switchToBranch(name) {
            const result = await api('switch-branch', { name });
            if (result.success) {
                alert('✅ Переключено на ' + name);
                closeModal('switchBranchModal');
                refreshAll();
            }
        }

        async function showBranches() {
            await api('branches');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }

        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) modal.classList.remove('active');
            });
        });

        // Enter key handlers
        document.getElementById('changeDescription').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') addChange();
        });

        document.getElementById('newBranchName').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') createBranch();
        });

        // Init
        refreshAll();
    </script>
</body>
</html>
"""

@app.route('/')
def index():
    return render_template_string(HTML_TEMPLATE)

# === Git API ===

@app.route('/api/branch', methods=['POST'])
def api_branch():
    result = run_git('branch', '--show-current')
    return jsonify(result)

@app.route('/api/pull', methods=['POST'])
def api_pull():
    return jsonify(run_git('pull'))

@app.route('/api/push', methods=['POST'])
def api_push():
    return jsonify(run_git('push'))

@app.route('/api/add-all', methods=['POST'])
def api_add_all():
    return jsonify(run_git('add', '-A'))

@app.route('/api/add-file', methods=['POST'])
def api_add_file():
    data = request.get_json() or {}
    file = data.get('file', '')
    if not file:
        return jsonify({'success': False, 'output': 'Файл не указан'})
    return jsonify(run_git('add', file))

@app.route('/api/commit', methods=['POST'])
def api_commit():
    data = request.get_json() or {}
    message = data.get('message', 'Update')
    return jsonify(run_git('commit', '-m', message))

@app.route('/api/changes-count', methods=['POST'])
def api_changes_count():
    result = run_git('status', '--porcelain')
    if not result['success']:
        return jsonify({'success': False, 'total': 0})

    lines = [l for l in result['output'].split('\n') if l.strip()]
    added = sum(1 for l in lines if l.startswith('A ') or l.startswith('??'))
    modified = sum(1 for l in lines if l.startswith(' M') or l.startswith('M '))
    deleted = sum(1 for l in lines if l.startswith(' D') or l.startswith('D '))

    return jsonify({
        'success': True,
        'total': len(lines),
        'added': added,
        'modified': modified,
        'deleted': deleted
    })

@app.route('/api/all-files', methods=['POST'])
def api_all_files():
    result = run_git('status', '--porcelain')
    if not result['success']:
        return jsonify({'success': False, 'files': []})

    files = []
    for line in result['output'].split('\n'):
        if line.strip():
            status = line[:2]
            name = line[3:]
            files.append({'status': status, 'name': name})

    return jsonify({'success': True, 'files': files})

@app.route('/api/last-commit', methods=['POST'])
def api_last_commit():
    result = run_git('log', '-1', '--format=%ar|%s')
    if result['success'] and result['output']:
        parts = result['output'].split('|', 1)
        return jsonify({
            'success': True,
            'time': parts[0] if parts else '—',
            'message': parts[1][:50] if len(parts) > 1 else '—'
        })
    return jsonify({'success': False})

@app.route('/api/sync-status', methods=['POST'])
def api_sync_status():
    # Check if remote exists
    remote_result = run_git('remote', 'get-url', 'origin')
    if not remote_result['success']:
        return jsonify({'hasRemote': False})

    # Fetch to update remote refs
    run_git('fetch', '--quiet')

    # Get ahead/behind counts
    result = run_git('rev-list', '--left-right', '--count', '@{upstream}...HEAD')
    if result['success'] and result['output']:
        parts = result['output'].split()
        if len(parts) >= 2:
            return jsonify({
                'hasRemote': True,
                'behind': int(parts[0]),
                'ahead': int(parts[1]),
                'remoteName': 'origin'
            })

    return jsonify({'hasRemote': True, 'ahead': 0, 'behind': 0, 'remoteName': 'origin'})

@app.route('/api/commits-history', methods=['POST'])
def api_commits_history():
    result = run_git('log', '--oneline', '-20', '--format=%h|%s|%an|%ar')
    if not result['success']:
        return jsonify({'success': False, 'commits': []})

    commits = []
    for line in result['output'].split('\n'):
        if '|' in line:
            parts = line.split('|')
            commits.append({
                'hash': parts[0],
                'message': parts[1] if len(parts) > 1 else '',
                'author': parts[2] if len(parts) > 2 else '',
                'date': parts[3] if len(parts) > 3 else ''
            })

    return jsonify({'success': True, 'commits': commits})

@app.route('/api/branches-list', methods=['POST'])
def api_branches_list():
    result = run_git('branch')
    if result['success']:
        lines = result['output'].split('\n')
        branches = []
        current = ''
        for line in lines:
            line = line.strip()
            if line.startswith('* '):
                current = line[2:]
                branches.append(current)
            elif line:
                branches.append(line)
        return jsonify({'success': True, 'branches': branches, 'current': current})
    return jsonify(result)

@app.route('/api/branches', methods=['POST'])
def api_branches():
    return jsonify(run_git('branch', '-a'))

@app.route('/api/create-branch', methods=['POST'])
def api_create_branch():
    data = request.get_json() or {}
    name = data.get('name', '')
    if not name:
        return jsonify({'success': False, 'output': 'Имя ветки не указано'})
    return jsonify(run_git('checkout', '-b', name))

@app.route('/api/switch-branch', methods=['POST'])
def api_switch_branch():
    data = request.get_json() or {}
    name = data.get('name', '')
    if not name:
        return jsonify({'success': False, 'output': 'Имя ветки не указано'})
    return jsonify(run_git('checkout', name))

# === Changelog API ===

@app.route('/api/get-changelog', methods=['POST'])
def api_get_changelog():
    return jsonify({'success': True, 'changelog': get_changelog()})

@app.route('/api/add-change', methods=['POST'])
def api_add_change():
    data = request.get_json() or {}
    change_type = data.get('type', 'improve')
    text = data.get('text', '')

    if not text:
        return jsonify({'success': False, 'output': 'Текст не указан'})

    changelog = get_changelog()
    changelog['pending'].append({
        'type': change_type,
        'text': text,
        'date': datetime.now().isoformat()
    })
    save_changelog(changelog)

    return jsonify({'success': True, 'output': f'Добавлено: {text}'})

@app.route('/api/remove-change', methods=['POST'])
def api_remove_change():
    data = request.get_json() or {}
    index = data.get('index', -1)

    changelog = get_changelog()
    if 0 <= index < len(changelog['pending']):
        removed = changelog['pending'].pop(index)
        save_changelog(changelog)
        return jsonify({'success': True, 'output': f'Удалено: {removed["text"]}'})

    return jsonify({'success': False, 'output': 'Неверный индекс'})

@app.route('/api/create-release', methods=['POST'])
def api_create_release():
    data = request.get_json() or {}
    bump_type = data.get('bumpType', 'patch')
    description = data.get('description', '')

    changelog = get_changelog()

    if not changelog['pending']:
        return jsonify({'success': False, 'output': 'Нет изменений для релиза'})

    # Calculate new version
    new_version = increment_version(changelog['version'], bump_type)

    # Create release entry
    release = {
        'version': new_version,
        'date': datetime.now().isoformat(),
        'description': description,
        'changes': changelog['pending'].copy()
    }

    # Update changelog
    changelog['releases'].insert(0, release)
    changelog['version'] = new_version
    changelog['pending'] = []
    save_changelog(changelog)

    # Create git tag
    tag_message = f"Release v{new_version}"
    if description:
        tag_message += f"\n\n{description}"

    # Add changelog changes to message
    for change in release['changes']:
        tag_message += f"\n- [{change['type']}] {change['text']}"

    run_git('tag', '-a', f'v{new_version}', '-m', tag_message)

    # Push tag
    run_git('push', 'origin', f'v{new_version}')

    return jsonify({
        'success': True,
        'output': f'Релиз v{new_version} создан!',
        'newVersion': new_version
    })

# === Settings API ===

@app.route('/api/check-git', methods=['POST'])
def api_check_git():
    git_dir = Path(REPO_PATH) / '.git'
    return jsonify({'initialized': git_dir.exists()})

@app.route('/api/check-ssh', methods=['POST'])
def api_check_ssh():
    return jsonify({'exists': SSH_PUB_KEY_PATH.exists()})

@app.route('/api/generate-ssh', methods=['POST'])
def api_generate_ssh():
    try:
        SSH_DIR.mkdir(parents=True, exist_ok=True)
        cmd = f'ssh-keygen -t ed25519 -C "ffideal-git-manager" -f "{SSH_KEY_PATH}" -N ""'
        result = subprocess.run(cmd, shell=True, capture_output=True, text=True, encoding='utf-8', errors='replace')

        if result.returncode == 0 or SSH_PUB_KEY_PATH.exists():
            if os.name == 'nt':
                subprocess.run(f'ssh-add "{SSH_KEY_PATH}"', shell=True, capture_output=True)

            config_path = SSH_DIR / 'config'
            config_content = f"""
Host github.com
    HostName github.com
    User git
    IdentityFile {SSH_KEY_PATH}
    IdentitiesOnly yes
"""
            existing = config_path.read_text(encoding='utf-8') if config_path.exists() else ''
            if 'github.com' not in existing:
                with open(config_path, 'a', encoding='utf-8') as f:
                    f.write(config_content)

            return jsonify({'success': True, 'output': 'SSH ключ создан!'})
        return jsonify({'success': False, 'output': result.stderr or 'Ошибка'})
    except Exception as e:
        return jsonify({'success': False, 'output': str(e)})

@app.route('/api/get-ssh-key', methods=['POST'])
def api_get_ssh_key():
    try:
        if SSH_PUB_KEY_PATH.exists():
            return jsonify({'success': True, 'key': SSH_PUB_KEY_PATH.read_text(encoding='utf-8').strip()})
        return jsonify({'success': False})
    except Exception as e:
        return jsonify({'success': False, 'output': str(e)})

@app.route('/api/get-remote', methods=['POST'])
def api_get_remote():
    return jsonify(run_git('remote', 'get-url', 'origin'))

@app.route('/api/set-remote', methods=['POST'])
def api_set_remote():
    data = request.get_json() or {}
    url = data.get('url', '')
    if not url:
        return jsonify({'success': False, 'output': 'URL не указан'})
    run_git('remote', 'remove', 'origin')
    return jsonify(run_git('remote', 'add', 'origin', url))

@app.route('/api/init', methods=['POST'])
def api_init():
    return jsonify(run_git('init'))

@app.route('/api/create-main-branches', methods=['POST'])
def api_create_main_branches():
    run_git('add', '-A')
    run_git('commit', '-m', 'Initial commit', '--allow-empty')
    run_git('branch', '-M', 'main')
    run_git('checkout', '-b', 'dev')
    run_git('checkout', 'main')
    return jsonify({'success': True, 'output': 'Ветки main и dev созданы'})

@app.route('/api/first-push', methods=['POST'])
def api_first_push():
    # Set upstream and push
    result = run_git('push', '-u', 'origin', 'HEAD')
    return jsonify(result)

@app.route('/api/get-user', methods=['POST'])
def api_get_user():
    name = run_git('config', 'user.name')
    email = run_git('config', 'user.email')
    return jsonify({
        'name': name['output'] if name['success'] else '',
        'email': email['output'] if email['success'] else ''
    })

@app.route('/api/set-user', methods=['POST'])
def api_set_user():
    data = request.get_json() or {}
    if data.get('name'):
        run_git('config', 'user.name', data['name'])
    if data.get('email'):
        run_git('config', 'user.email', data['email'])
    return jsonify({'success': True, 'output': 'Данные сохранены'})

@app.route('/api/test-connection', methods=['POST'])
def api_test_connection():
    result = subprocess.run('ssh -T git@github.com', shell=True, capture_output=True, text=True, encoding='utf-8', errors='replace')
    output = result.stdout + result.stderr
    success = 'successfully authenticated' in output.lower() or 'hi ' in output.lower()
    return jsonify({'success': success, 'output': output})

if __name__ == '__main__':
    print()
    print("  ╔══════════════════════════════════════╗")
    print("  ║         Git Manager v2.1             ║")
    print("  ╠══════════════════════════════════════╣")
    print(f"  ║  Репозиторий: {REPO_PATH[:24]}...  ║")
    print("  ║  Открой: http://localhost:5000       ║")
    print("  ╚══════════════════════════════════════╝")
    print()
    app.run(debug=True, port=5000)
