import json
import time
import requests

# Проверь путь: у тебя сейчас "bridge/bridge/next.php".
# Если папка одна, должно быть "https://ffideal.ru/bridge/next.php".
NEXT_URL  = "https://ffideal.ru/bridge/bridge/next.php"
BRANCH_CODE = "main"
FLASK_URL = "http://127.0.0.1:5000/receive"   # ← ЛОКАЛЬНО!


def prepare_payload(raw_text: str):
    """Преобразуем сообщение из очереди в JSON для локального сервера."""
    if not raw_text:
        return {"type": "empty"}

    try:
        data = json.loads(raw_text)
    except json.JSONDecodeError:
        return {"type": "text", "text": raw_text}

    if isinstance(data, dict):
        return data

    return {"type": "text", "text": raw_text}

def main():
    print("Клиент запущен. Забираю с сайта и отправляю во Flask...")
    sess = requests.Session()
    while True:
        try:
            queue_url = f"{NEXT_URL}?branch={BRANCH_CODE}"
            r = sess.get(queue_url, timeout=15)
            r.raise_for_status()
            data = r.json()
            msg = data.get("message")
            if msg:
                text = (msg.get("text") or "")
                payload = prepare_payload(text)
                rr = sess.post(FLASK_URL, json=payload, timeout=20)
                rr.raise_for_status()
                print("→ Доставлено во Flask:", payload.get("type"), text[:80])
            else:
                time.sleep(1.5)
        except Exception as e:
            print("Ошибка:", e)
            time.sleep(3)

if __name__ == "__main__":
    main()
