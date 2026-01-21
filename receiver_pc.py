import base64
import json
import os
import platform
import subprocess
import sys
import tempfile
import threading
import time
from typing import Any, Dict, Optional

from flask import Flask, jsonify, request


CONFIG_FILE = os.path.join(os.path.dirname(__file__), "print_client_config.json")
SUMATRA_CANDIDATES = [
    r"C:\\Program Files\\SumatraPDF\\SumatraPDF.exe",
    r"C:\\Program Files (x86)\\SumatraPDF\\SumatraPDF.exe",
]

try:
    import win32print  # type: ignore
except ImportError:  # pragma: no cover
    win32print = None


app = Flask(__name__)

CLIENT_CONFIG: Dict[str, Any] = {}
SELECTED_PRINTER: Optional[str] = None
SUMATRA_PATH: Optional[str] = None


def load_client_config() -> Dict[str, Any]:
    try:
        with open(CONFIG_FILE, "r", encoding="utf-8") as fh:
            data = json.load(fh)
            if isinstance(data, dict):
                return data
    except FileNotFoundError:
        pass
    except json.JSONDecodeError as exc:
        print("! Не удалось прочитать print_client_config.json:", exc)
    return {}


def save_client_config() -> None:
    if not CLIENT_CONFIG:
        return
    try:
        with open(CONFIG_FILE, "w", encoding="utf-8") as fh:
            json.dump(CLIENT_CONFIG, fh, ensure_ascii=False, indent=2)
    except OSError as exc:
        print("! Не удалось сохранить print_client_config.json:", exc)


def detect_sumatra_path() -> Optional[str]:
    env_paths = [
        os.environ.get("SUMATRA_PDF"),
        os.environ.get("SUMATRA_PATH"),
    ]
    for path in env_paths:
        if path and os.path.exists(path):
            return path

    configured = CLIENT_CONFIG.get("sumatra_path")
    if isinstance(configured, str) and os.path.exists(configured):
        return configured

    for candidate in SUMATRA_CANDIDATES:
        if os.path.exists(candidate):
            return candidate

    return None


def choose_printer_interactively() -> Optional[str]:
    if not win32print:
        return None

    try:
        printers = win32print.EnumPrinters(
            win32print.PRINTER_ENUM_LOCAL | win32print.PRINTER_ENUM_CONNECTIONS
        )
    except Exception as exc:  # pragma: no cover - depends on OS
        print("! Не удалось получить список принтеров:", exc)
        return None

    names = [p[2] for p in printers if len(p) > 2]
    default_printer = None
    try:
        default_printer = win32print.GetDefaultPrinter()
    except Exception:
        default_printer = None

    if not names:
        return default_printer

    if not sys.stdin.isatty():
        return default_printer

    print("Доступные принтеры:")
    for idx, name in enumerate(names, 1):
        mark = " (по умолчанию)" if default_printer and name == default_printer else ""
        print(f"  {idx}. {name}{mark}")

    choice = input("Введите номер принтера (Enter — использовать по умолчанию): ").strip()
    if choice.isdigit():
        index = int(choice) - 1
        if 0 <= index < len(names):
            return names[index]

    return default_printer


def ensure_configuration() -> None:
    global CLIENT_CONFIG, SELECTED_PRINTER, SUMATRA_PATH

    CLIENT_CONFIG = load_client_config()
    changed = False

    env_printer = os.environ.get("PRINT_PRINTER_NAME") or os.environ.get("PRINTER_NAME")
    config_printer = CLIENT_CONFIG.get("printer_name")
    if isinstance(config_printer, str) and config_printer.strip():
        SELECTED_PRINTER = config_printer.strip()
    elif env_printer:
        SELECTED_PRINTER = env_printer.strip()

    if not SELECTED_PRINTER and platform.system().lower().startswith("win"):
        selected = choose_printer_interactively()
        if selected:
            SELECTED_PRINTER = selected
            CLIENT_CONFIG["printer_name"] = selected
            changed = True

    SUMATRA_PATH = detect_sumatra_path()
    if SUMATRA_PATH and CLIENT_CONFIG.get("sumatra_path") != SUMATRA_PATH:
        CLIENT_CONFIG["sumatra_path"] = SUMATRA_PATH
        changed = True

    if changed:
        save_client_config()

    print("→ Используемый принтер:", SELECTED_PRINTER or "по умолчанию ОС")
    if SUMATRA_PATH:
        print("→ Программа SumatraPDF:", SUMATRA_PATH)
    else:
        print("→ SumatraPDF не найдена. Будет использован стандартный механизм печати ОС.")


ensure_configuration()


def schedule_cleanup(path: str, delay: int = 120) -> None:
    def _cleanup():
        time.sleep(delay)
        try:
            if os.path.exists(path):
                os.remove(path)
                print("[cleanup] Временный файл удалён:", path)
        except Exception as exc:
            print("[cleanup] Не удалось удалить временный файл:", exc)

    threading.Thread(target=_cleanup, daemon=True).start()


def print_pdf_file(pdf_path: str, job_printer: Optional[str] = None) -> None:
    system = platform.system().lower()
    print(f"→ Печать файла {pdf_path} (платформа: {system})")

    if system.startswith("win"):
        target_printer = job_printer or SELECTED_PRINTER

        if SUMATRA_PATH and target_printer and os.path.exists(SUMATRA_PATH):
            cmd = [
                SUMATRA_PATH,
                "-print-to",
                target_printer,
                "-exit-on-print",
                "-silent",
                pdf_path,
            ]
            try:
                subprocess.run(cmd, check=True)
                print(f"   SumatraPDF: отправлено на '{target_printer}'")
                return
            except subprocess.CalledProcessError as exc:
                print("   SumatraPDF завершилась с ошибкой:", exc)
            except FileNotFoundError:
                print("   SumatraPDF не найдена по пути:", SUMATRA_PATH)

        try:
            import win32api  # type: ignore

            win32api.ShellExecute(0, "print", pdf_path, None, ".", 0)
            print("   win32api: задание на печать отправлено по умолчанию")
            return
        except Exception as exc:
            print("   win32api недоступен, пробуем os.startfile", exc)
            try:
                os.startfile(pdf_path, "print")  # type: ignore[attr-defined]
                print("   os.startfile: задание на печать отправлено")
                return
            except Exception as inner_exc:
                raise RuntimeError(f"Не удалось отправить PDF на печать: {inner_exc}")

    # Linux / macOS
    commands = [["lp", pdf_path], ["lpr", pdf_path]]
    last_error = None
    for cmd in commands:
        try:
            subprocess.run(cmd, check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            print(f"   {' '.join(cmd)}: задание на печать отправлено")
            return
        except FileNotFoundError as exc:
            last_error = exc
        except subprocess.CalledProcessError as exc:
            last_error = exc

    raise RuntimeError(f"Не найден подходящий способ печати: {last_error}")


def handle_pdf_job(job: dict):
    pdf_base64 = job.get("pdf_base64") or job.get("pdf")
    if not pdf_base64:
        raise ValueError("В задаче нет данных PDF")

    try:
        pdf_bytes = base64.b64decode(pdf_base64)
    except (ValueError, TypeError) as exc:
        raise ValueError("Не удалось декодировать PDF: %s" % exc)

    filename = job.get("filename") or "fbs_print.pdf"
    prefix = filename.replace(" ", "_")[:40] or "fbs"
    with tempfile.NamedTemporaryFile(delete=False, prefix=prefix + "_", suffix=".pdf") as tmp:
        tmp.write(pdf_bytes)
        temp_path = tmp.name

    try:
        printer_override = job.get("printer") if isinstance(job.get("printer"), str) else None
        print_pdf_file(temp_path, printer_override)
        schedule_cleanup(temp_path)
    except Exception:
        # сохраняем файл для диагностики
        print("! Ошибка печати, файл оставлен для анализа:", temp_path)
        raise


@app.route("/receive", methods=["POST"])
def receive():
    job = request.get_json(silent=True)

    if not job:
        text = request.get_data(as_text=True)
        print("Получен текст без JSON:", text)
        return jsonify({"status": "ok", "mode": "text"})

    job_type = (job.get("type") or "text").lower()
    print("Новая задача:", job_type)

    if job_type in {"fbs_pdf", "pdf", "print"}:
        try:
            handle_pdf_job(job)
        except Exception as exc:
            print("! Ошибка обработки PDF:", exc)
            return jsonify({"status": "error", "message": str(exc)}), 500
        return jsonify({"status": "ok", "printed": True})

    if job_type == "text":
        print("Получен текст:", job.get("text", ""))
        return jsonify({"status": "ok", "printed": False})

    print("Неизвестный тип задачи:", job)
    return jsonify({"status": "ok", "printed": False, "unknown_type": job_type})


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5000)
