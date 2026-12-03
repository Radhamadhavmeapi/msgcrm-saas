---
title: API से WhatsApp मैसेज भेजें
summary: एक API call से अपनी वेबसाइट या सॉफ़्टवेयर से टेक्स्ट मैसेज भेजें।
keywords: api से मैसेज, send message api, post messages, curl, php, node, python, idempotency, number_id, टेक्स्ट मैसेज, rest api
---

## यह क्या करता है

आपकी वेबसाइट या सॉफ़्टवेयर एक **API call** (आपका server इंटरनेट पर जो request भेजता है) से :app के ज़रिए WhatsApp मैसेज भेज सकता है।
मैसेज आपके जुड़े हुए नंबर से जाता है, बिल्कुल हाथ से भेजे मैसेज की तरह।

उदाहरण: Patel Sweets की वेबसाइट पर ऑर्डर होते ही वेबसाइट API call करती है, और ग्राहक को WhatsApp पर "Hi Asha, your order A123 is confirmed!" मिलता है।

## शुरू करने से पहले

- `messages.send` scope वाली API key: [API key बनाएँ और संभालें](/docs/api-keys)।
- जुड़ा हुआ WhatsApp नंबर: [अपना नंबर जोड़ें](/docs/connect-qr)।
- एक डेवलपर (या आप) जो वेबसाइट या server में कुछ लाइन कोड जोड़ सके।

## स्टेप्स

1. **Developer** खोलें। **API keys** टैब पर **Base URL** कॉपी करें। यही आपका API base URL है, जैसे `https://loginapi.msgcrm.in/api/v1`। आपके अकाउंट पर यह अलग हो सकता है, इसलिए हमेशा वहीं दिखा URL इस्तेमाल करें।
2. अपने नंबर की ID ढूँढें। **Playground** टैब खोलें: **Number** बॉक्स में ID `#1`, `#2`… जैसी दिखती है।
3. अपने base URL + `/messages` पर `POST` request भेजें, इन हिस्सों के साथ:
   - Header `Authorization: Bearer <आपकी key>` (पूरी key, जो `msk_` से शुरू होती है)।
   - Header `Content-Type: application/json`।
   - Header `Idempotency-Key`, इस मैसेज के लिए एक अलग वैल्यू के साथ (नीचे देखें)।
   - JSON body जिसमें `number_id`, `to`, `type` और `text` हों।
4. जवाब देखें। `201` का मतलब मैसेज चला गया।

   ![Playground में POST /messages चुना हुआ और उसकी उदाहरण JSON body](/docs/img/developers/playground-send.webp)

### Body के फ़ील्ड

| फ़ील्ड | ज़रूरी | क्या डालें |
|---|---|---|
| `number_id` | हाँ | जिस नंबर से भेजना है उसकी ID, जैसे `1` |
| `to` | हाँ | ग्राहक का फ़ोन, country code के साथ, जैसे `+919876543210` |
| `type` | हाँ | सामान्य मैसेज के लिए `text` |
| `text` | `text` के लिए हाँ | मैसेज, 4096 अक्षर तक |
| `variables` | नहीं | टेक्स्ट के लिए extra वैल्यू, जैसे `{"order_id": "A123"}` से `{{order_id}}` भरता है |

टेक्स्ट में कॉन्टैक्ट की जानकारी जैसे `{{first_name}}`, fallback जैसे `{{first_name|there}}` और spintax जैसे `{Hi|Hello}` भी चलते हैं। देखें [Variables और spintax](/docs/variables-spintax)।

### cURL

```bash
curl -X POST 'https://loginapi.msgcrm.in/api/v1/messages' \
  -H 'Authorization: Bearer msk_your_key_here' \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: order-A123-confirmation' \
  -d '{"number_id": 1, "to": "+919876543210", "type": "text", "text": "Hi {{first_name|there}}, your order {{order_id}} is confirmed!", "variables": {"order_id": "A123"}}'
```

### PHP

```php
<?php
$ch = curl_init('https://loginapi.msgcrm.in/api/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . getenv('WA_API_KEY'),
        'Content-Type: application/json',
        'Idempotency-Key: order-A123-confirmation',
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'number_id' => 1,
        'to' => '+919876543210',
        'type' => 'text',
        'text' => 'Hi {{first_name|there}}, your order {{order_id}} is confirmed!',
        'variables' => ['order_id' => 'A123'],
    ]),
]);
$response = json_decode(curl_exec($ch), true);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
```

### Node.js

```js
const res = await fetch('https://loginapi.msgcrm.in/api/v1/messages', {
  method: 'POST',
  headers: {
    Authorization: `Bearer ${process.env.WA_API_KEY}`,
    'Content-Type': 'application/json',
    'Idempotency-Key': 'order-A123-confirmation',
  },
  body: JSON.stringify({
    number_id: 1,
    to: '+919876543210',
    type: 'text',
    text: 'Hi {{first_name|there}}, your order {{order_id}} is confirmed!',
    variables: { order_id: 'A123' },
  }),
});
const data = await res.json();
```

### Python

```python
import os, requests

res = requests.post(
    "https://loginapi.msgcrm.in/api/v1/messages",
    headers={
        "Authorization": f"Bearer {os.environ['WA_API_KEY']}",
        "Idempotency-Key": "order-A123-confirmation",
    },
    json={
        "number_id": 1,
        "to": "+919876543210",
        "type": "text",
        "text": "Hi {{first_name|there}}, your order {{order_id}} is confirmed!",
        "variables": {"order_id": "A123"},
    },
)
print(res.status_code, res.json())
```

### Idempotency-Key क्या है?

**Idempotency-Key** एक मैसेज के लिए आपका चुना हुआ लेबल है, जैसे `order-A123-confirmation`। अगर आपका server वही request दो बार भेज दे (जैसे network error के बाद), तो :app मैसेज सिर्फ़ एक बार भेजता है और पहला जवाब ही दोबारा लौटाता है।

- हर नए मैसेज के लिए नई key लें। वही key सिर्फ़ उसी मैसेज को दोबारा भेजने (retry) पर इस्तेमाल करें।
- Keys 24 घंटे याद रहती हैं और 100 अक्षर तक की हो सकती हैं।
- वही key अलग body के साथ भेजने पर `409` error आता है।

## जाँचें कि काम हुआ

सफल call पर `201` और मैसेज की जानकारी आती है:

```json
{
  "data": {
    "id": 1001,
    "number_id": 1,
    "to": "919876543210",
    "direction": "out",
    "type": "text",
    "status": "sent",
    "wa_message_id": "3EB0C4F2A1B2",
    "created_at": "2026-12-03T10:15:00+05:30",
    "delivered_at": null,
    "read_at": null
  }
}
```

- मैसेज उस ग्राहक की **Live Chat** में भी दिखता है।
- बाद में status देखने के लिए `GET /messages/1001` (scope `messages.read`) call करें, या delivered और read होने पर `message.status` [webhook](/docs/webhooks) पाएँ।

## टिप्स और आम गलतियाँ

- Key को server की setting में रखें (जैसे ऊपर `WA_API_KEY`), visitors को दिखने वाले पेज कोड में कभी नहीं।
- बाकी type भी ऐसे ही चलते हैं: `image`, `video`, `audio` और `document` (`media_url` या `media_id` और चाहें तो `caption` के साथ), `template` (`template_id` के साथ), `location`, `contact`, `poll` और `buttons`। देखें [API documentation](/docs/api)।
- Template की ID वह संख्या है जो उसे edit करते समय address bar में दिखती है, जैसे `/templates/12/edit` मतलब `12`।
- बहुत लोगों को भेजने के लिए `POST /messages/bulk` इस्तेमाल करें। यह कैंपेन की तरह धीरे-धीरे, gap के साथ भेजता है। `POST /messages` को loop में न चलाएँ।
- Opt-out कर चुके कॉन्टैक्ट को `422 opted_out` के साथ मना कर दिया जाता है। देखें [API errors](/docs/api-errors)।

> [!WARNING]
> सिर्फ़ उन्हीं लोगों को भेजें जिन्होंने आपसे मैसेज माँगा हो, जैसे अभी ऑर्डर करने वाले ग्राहक। API से बहुत सारे बिन माँगे मैसेज भेजने पर WhatsApp आपका नंबर बैन कर सकता है। पढ़ें [बैन से कैसे बचें](/docs/ban-safety)।

## आगे क्या

- [Webhooks से events पाएँ](/docs/webhooks)
- [API errors समझें](/docs/api-errors)
- पूरा reference: [API documentation](/docs/api)
