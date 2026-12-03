---
title: Webhooks से events पाएँ
summary: मैसेज आते ही, डिलीवर होते ही या डील जीतते ही :app आपके server को तुरंत बताएगा।
keywords: webhook, वेबहुक, events, callback, signature, hmac, sha256, verify, retry, दोबारा भेजना, message.incoming, message.status, payload, replay
---

## यह क्या करता है

**Webhook** :app से आपके server को भेजा गया एक संदेश है। जब कुछ होता है (नया WhatsApp मैसेज, डिलीवरी की जानकारी, जीती हुई डील), तो :app उसकी जानकारी आपके चुने हुए वेब पते पर भेज देता है।
आपका server उसे सेव कर सकता है, जवाब दे सकता है, या किसी दूसरे सिस्टम को अपडेट कर सकता है, बिना बार-बार :app से पूछे।

उदाहरण: Iyer Clinic को हर मरीज़ के मैसेज पर `message.incoming` webhook मिलता है, और उनका booking सॉफ़्टवेयर उसे मरीज़ की फ़ाइल में जोड़ देता है।

## शुरू करने से पहले

- आप workspace के **Owner** या **Admin** हों: [टीम और रोल](/docs/team-roles)।
- आपके server पर एक वेब पता जो `POST` request ले सके। यह `https://` से शुरू हो और इंटरनेट से खुल सके।
- एक डेवलपर जो उस पते पर कोड जोड़ सके।

## स्टेप्स

### Webhook जोड़ें

1. **Developer** पर जाएँ और **Webhooks** टैब पर क्लिक करें।
2. **New webhook** पर क्लिक करें।
3. **URL (https)** में अपने server का पता डालें, जैसे `https://patelsweets.in/hooks/whatsapp`।
4. **Events** में जो events चाहिए उन्हें टिक करें। `message.incoming` और `message.status` पहले से टिक होते हैं।

   ![New webhook विंडो: URL बॉक्स और events की लिस्ट](/docs-img/developers/webhook-new-dialog.webp)

5. **Create webhook** पर क्लिक करें।
6. **Signing secret** बॉक्स दिखेगा। यह `whsec_` से शुरू होता है। इसे कॉपी करके अपने server पर रखें। यह सिर्फ़ एक बार दिखता है।

### टेस्ट करें

1. Webhook की लाइन में **Send test** पर क्लिक करें। :app एक `ping` event भेजता है।

   ![सेव किया गया webhook: उसके events, Send test बटन और नीचे delivery log](/docs-img/developers/webhooks-list.webp)

2. Webhooks के नीचे delivery log देखें। हर लाइन में **Event**, **Status**, **Response** और **When** दिखता है।
3. पूरे टेस्ट के लिए **Webhook tester** टैब खोलें। **Send to** में अपना URL और **Event** में कोई event चुनें, फिर **Send test event** पर क्लिक करें। आपको दिखेगा कि क्या भेजा गया और आपके server ने क्या जवाब दिया।

   ![Webhook tester टैब: Send to, Event और Send test event बटन](/docs-img/developers/webhook-tester.webp)

### Events

| Event | कब भेजा जाता है |
|---|---|
| `message.incoming` | ग्राहक आपको WhatsApp मैसेज भेजे |
| `message.status` | भेजा गया मैसेज `sent`, `delivered`, `read` या `failed` हो |
| `number.status` | नंबर `connected`, `disconnected` या `logged_out` हो |
| `contact.created` | नया कॉन्टैक्ट जुड़े (हाथ से, import, API, फ़ॉर्म…) |
| `campaign.completed` | कैंपेन पूरा हो |
| `flow.completed` | चैटबॉट flow अपने अंत तक पहुँचे |
| `flow.handoff` | चैटबॉट flow चैट किसी इंसान को सौंपे |
| `form.submitted` | कोई आपका chat फ़ॉर्म भरे |
| `deal.stage_changed` | डील दूसरे stage में जाए |
| `deal.won` / `deal.lost` | डील जीती या हारी mark हो |

### आपके server को क्या मिलता है

हर webhook एक `POST` होता है, ऐसी JSON body के साथ (यहाँ `message.incoming`):

```json
{
  "id": "evt_01jexample7k2m9q4r5s6t7v8w9",
  "event": "message.incoming",
  "created_at": "2026-12-03T10:15:00+05:30",
  "workspace_id": 12,
  "data": {
    "message_id": 5531,
    "wa_message_id": "3EB0C4F2A1B2",
    "number_id": 1,
    "from": "919876543210",
    "name": "Asha Rao",
    "contact_id": 42,
    "type": "text",
    "text": "Is the Diwali hamper still available?",
    "received_at": "2026-12-03T10:15:00+05:30"
  }
}
```

हर event का `id` अलग होता है। एक ही `id` दो बार मिले तो दूसरे को छोड़ दें।

### Signature जाँचें

कोई भी आपके पते पर नकली request भेज सकता है। यह पक्का करने के लिए कि request :app से ही आई है, **signature** जाँचें: यह आपके signing secret और body से बना एक code है।

हर webhook में यह header होता है:

```
X-Webhook-Signature: t=1764736500,v1=5f2c…e91a
```

- `t` भेजने का समय है (Unix seconds में)।
- `v1` HMAC-SHA256 है (डेटा पर signature लगाने का एक standard तरीका): `t` + `.` + raw body वाले टेक्स्ट का, आपके signing secret से, hex में।
- 13 दिसंबर 2026 से पहले जोड़े गए webhooks को यही value एक पुराने header नाम में भी मिलती है, ताकि उसके लिए लिखा code चलता रहे। नए code में `X-Webhook-Signature` पढ़ें।

आपका server `v1` दोबारा बनाकर मिलाता है। Body को **raw** यानी बिल्कुल वैसे ही इस्तेमाल करें जैसी मिली, JSON parse करने से पहले।

#### PHP

```php
<?php
$secret = getenv('WA_WEBHOOK_SECRET'); // whsec_...
$body = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';

parse_str(str_replace(',', '&', $header), $sig); // ['t' => ..., 'v1' => ...]
$expected = hash_hmac('sha256', ($sig['t'] ?? '') . '.' . $body, $secret);

if (empty($sig['v1']) || !hash_equals($expected, $sig['v1']) || abs(time() - (int) $sig['t']) > 300) {
    http_response_code(401);
    exit;
}

$event = json_decode($body, true);
// ... save $event['data'] ...
http_response_code(200);
```

#### Node.js (Express)

```js
const express = require('express');
const crypto = require('crypto');
const app = express();

app.post('/hooks/whatsapp', express.raw({ type: 'application/json' }), (req, res) => {
  const header = req.get('X-Webhook-Signature') || '';
  const sig = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const expected = crypto
    .createHmac('sha256', process.env.WA_WEBHOOK_SECRET)
    .update(`${sig.t}.${req.body}`)
    .digest('hex');

  const ok = sig.v1 && sig.v1.length === expected.length &&
    crypto.timingSafeEqual(Buffer.from(sig.v1), Buffer.from(expected)) &&
    Math.abs(Date.now() / 1000 - Number(sig.t)) < 300;
  if (!ok) return res.sendStatus(401);

  const event = JSON.parse(req.body);
  // ... save event.data ...
  res.sendStatus(200);
});
```

#### Python (Flask)

```python
import hmac, hashlib, os, time
from flask import Flask, request, abort

app = Flask(__name__)

@app.post("/hooks/whatsapp")
def hook():
    body = request.get_data()
    sig = dict(p.split("=", 1) for p in request.headers.get("X-Webhook-Signature", "").split(",") if "=" in p)
    expected = hmac.new(os.environ["WA_WEBHOOK_SECRET"].encode(), f"{sig.get('t', '')}.".encode() + body, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig.get("v1", "")) or abs(time.time() - int(sig.get("t", 0))) > 300:
        abort(401)
    event = request.get_json()
    # ... save event["data"] ...
    return "", 200
```

5 मिनट (300 सेकंड) वाली समय जाँच किसी पुराने, कॉपी किए webhook को दोबारा भेजने से रोकती है।

## जाँचें कि काम हुआ

- **Send test** के बाद delivery log में `ping` लाइन status **success** और आपके server के जवाब (जैसे `200`) के साथ दिखती है।
- Webhook की लाइन में **last success** और समय दिखता है।

## टिप्स और आम गलतियाँ

- **जल्दी जवाब दें।** 10 सेकंड के अंदर कोई भी `2xx` code (जैसे `200`) लौटाएँ। धीमा काम जवाब देने के बाद करें।
- **Retry (दोबारा भेजना)।** कोई और जवाब, या जवाब न आना, failure गिना जाता है। :app 1 मिनट, 5 मिनट, 30 मिनट, 2 घंटे और 12 घंटे बाद फिर कोशिश करता है (कुल लगभग 14 घंटे)। उसके बाद delivery **failed** mark होती है।
- **Replay।** Server ठीक कर लिया? delivery की लाइन में **Replay** पर क्लिक करके उसे दोबारा भेजें।
- Webhook की लाइन बताती है कि लगातार कितनी **failures in a row** हुईं। अगली सफलता पर यह शून्य हो जाता है।
- Delivery log सबसे नई 50 deliveries दिखाता है।
- आपका पता public `https` होना चाहिए। Local या private पते (जैसे `localhost` या `192.168.…`) नहीं चलते।
- Signing secret खो गया? Webhook डिलीट करके दोबारा बनाएँ, नया secret मिलेगा।
- **Webhook tester** के test events में `"test": true` होता है और ये delivery log में सेव नहीं होते। इनका sample `data` असली events से थोड़ा अलग हो सकता है, इसलिए ऊपर की टेबल और उदाहरण के हिसाब से कोड बनाएँ।

## आगे क्या

- [API errors समझें](/docs/api-errors)
- [अपनी दुकान और टूल जोड़ें](/docs/integrations)
- पूरा reference: [API documentation](/docs/api)
