import json
import os
import sys
import time
import urllib.error
import urllib.request

BASE_URL = os.environ.get("CHAT_TEST_BASE_URL", "http://localhost:8080")
EMAIL = os.environ.get("CHAT_TEST_EMAIL")
PASSWORD = os.environ.get("CHAT_TEST_PASSWORD")


def post(path, payload, token=None):
    headers = {"Content-Type": "application/json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    request = urllib.request.Request(
        BASE_URL + path,
        data=json.dumps(payload).encode("utf-8"),
        headers=headers,
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            return response.status, json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read().decode("utf-8"))


def login():
    if not EMAIL or not PASSWORD:
        print("Set CHAT_TEST_EMAIL and CHAT_TEST_PASSWORD for authenticated chatbot tests.")
        sys.exit(2)
    status, body = post("/api/user/login.php", {"email": EMAIL, "password": PASSWORD})
    if status != 200 or not body.get("access_token"):
        raise RuntimeError("Login failed: " + json.dumps(body))
    return body["access_token"]


NORMAL_CASES = [
    ("CT01 greeting", "Hello", ["hello", "allride"]),
    ("CT02 refund", "Tell me the refund policy", ["refund", "24 hours"]),
    ("CT03 cancellation", "What is the cancellation policy?", ["cancel", "24 hours"]),
    ("CT04 booking", "How can I book a ticket?", ["departure", "destination", "seat"]),
    ("CT05 payment", "What are payment methods?", ["easypaisa", "jazzcash", "bank transfer"]),
    ("CT06 fare", "What is the fare today?", ["pkr"]),
    ("CT07 routes", "Tell me about all routes available", ["route", "available"]),
    ("CT08 baggage", "What is the baggage allowance?", ["20 kg", "5 kg"]),
    ("CT09 prohibited", "What items are not allowed?", ["weapon", "flammable", "hazardous"]),
    ("CT10 terminal", "Where is the boarding terminal?", ["terminal", "support"]),
    ("CT11 casual", "Nothing, just casual", ["allride"]),
    ("CT12 thanks", "Thank you", ["welcome"]),
]

COMPLAINT_CASES = [
    ("C01 complaint trigger", "I want to complain about the driver", ["date of the journey"]),
    ("C02 AC trigger", "The bus AC was not working", ["date of the journey"]),
    ("C03 double charge", "I was charged twice", ["date of the journey"]),
    ("C04 late bus", "The bus arrived three hours late", ["date of the journey"]),
]

COMPLAINT_WORKFLOWS = [
    ("CW01 AC with 23 Nov", [
        "The bus AC was not working",
        "23 Nov",
        "source of the bus is Karachi and the destination is Peshawar",
    ]),
    ("CW02 AC with full date", [
        "The bus AC was not working",
        "23 November 2024",
        "Karachi to Peshawar",
    ]),
    ("CW03 AC with today date", [
        "The bus AC was not working",
        "today date",
        "Karachi to Peshawar",
    ]),
]


def answer_text(body):
    return str(body.get("answer") or body.get("message") or "").lower()


def run(token):
    failures = []

    def chat(message):
        nonlocal token
        status, body = post("/api/support/chat.php", {"message": message, "history": []}, token)
        if status == 401:
            token = login()
            status, body = post("/api/support/chat.php", {"message": message, "history": []}, token)
        if status == 429:
            time.sleep(65)
            status, body = post("/api/support/chat.php", {"message": message, "history": []}, token)
        return status, body

    for name, message, expected_terms in NORMAL_CASES:
        status, body = chat(message)
        answer = answer_text(body)
        missing = [term for term in expected_terms if term not in answer]
        if status != 200 or missing or body.get("intents") == ["complaint"]:
            failures.append((name, status, missing, body))

    for name, message, expected_terms in COMPLAINT_CASES:
        status, body = chat(message)
        answer = answer_text(body)
        missing = [term for term in expected_terms if term not in answer]
        forbidden = ["mismatch", "submitted successfully", "reference number"]
        if status != 200 or missing:
            failures.append((name, status, missing, body))
        elif any(word in answer for word in forbidden[:3]):
            failures.append((name, status, ["unexpected verification or submission phrase"], body))

        chat("Cancel this complaint")

    for name, messages in COMPLAINT_WORKFLOWS:
        for index, message in enumerate(messages):
            status, body = chat(message)
            answer = answer_text(body)
            if status != 200:
                failures.append((name, status, ["workflow request failed"], body))
                break
            if index == len(messages) - 1:
                if "route" not in answer and "summary" not in answer and "verify" not in answer and "booking" not in answer:
                    failures.append((name, status, ["workflow did not progress after route/date answers"], body))
        chat("Cancel this complaint")

    print(json.dumps({"failures": failures, "failure_count": len(failures)}, indent=2))
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(run(login()))
