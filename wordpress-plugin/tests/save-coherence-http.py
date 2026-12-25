"""Richiesta AJAX autenticata sul solo banco locale del workflow."""
import http.cookiejar
import json
import os
import sys
import time
import urllib.parse
import urllib.request

base = "http://127.0.0.1:8059/"
ajax = base + "wp-admin/admin-ajax.php?action=mi_probe61"
client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
for attempt in range(20):
    try:
        client.open(base + "wp-login.php", timeout=10).read()
        break
    except OSError:
        time.sleep(0.25)
login = {"log": "lab", "pwd": os.environ["LAB_PASS"], "testcookie": "1", "redirect_to": base}
client.open(base + "wp-login.php", urllib.parse.urlencode(login).encode(), timeout=20).read()
nonce = json.load(client.open(ajax, timeout=15))["data"]
post = urllib.parse.urlencode({"mi_event_nonce": nonce, "mi_event_location": "HTTP"}).encode()
response = client.open(ajax, post, timeout=20)
result = json.load(response)
print("HTTP61", sys.argv[1], response.status, json.dumps(result))
assert response.status == 200 and result["success"] and result["data"]["sentinel"] == "HTTP"
diff = result["data"]["unexpected"]
if sys.argv[1] == "base":
    assert "_mi_marketing_enabled" in diff
else:
    assert diff == []

