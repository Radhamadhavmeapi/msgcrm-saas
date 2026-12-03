---
title: API errors समझें
summary: हर API error code का मतलब और उसे ठीक करने का तरीका।
keywords: api error, एरर, error code, 401, 403, 404, 409, 422, 429, 500, rate limit, validation failed, opted_out, retry-after, समस्या
---

## यह क्या करता है

जब API आपका काम नहीं कर पाता, तो वह **error** लौटाता है: एक संख्या (HTTP status) और एक छोटा code जो कारण बताता है।
इस पेज पर :app के हर code और उसके हल की लिस्ट है।

उदाहरण: Sharma Traders की वेबसाइट को `422 number_not_connected` मिलता है। वे फ़ोन दोबारा जोड़ते हैं और अगला मैसेज चला जाता है।

## शुरू करने से पहले

- एक API key: [API key बनाएँ और संभालें](/docs/api-keys)।
- मददगार: [playground](/docs/api-playground), ताकि फ़ेल होने वाली request दोहराकर जवाब देख सकें।

## स्टेप्स

1. जवाब में HTTP status (जैसे `422`) और `code` पढ़ें।
2. नीचे की टेबल में वह code ढूँढें।
3. "क्या करें" कॉलम में लिखा काम करें।
4. हाल के errors देखने के लिए **Developer** → **Request log** पर जाएँ। **Status** कॉलम में संख्या और उसके पास error code दिखता है।

   ![Request log: status संख्या और insufficient_scope जैसे error code](/docs/img/developers/request-log.webp)

### Error कैसा दिखता है

हर error का रूप एक जैसा होता है:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The request is invalid.",
    "details": {
      "to": ["The to field is required."]
    }
  }
}
```

- `code`: एक तय शब्द जिसे आपका सॉफ़्टवेयर जाँच सकता है।
- `message`: लोगों के लिए छोटा सा कारण।
- `details`: सिर्फ़ `validation_failed` में; हर गलत फ़ील्ड की लिस्ट।

### Key और access के errors

| Status | Code | मतलब | क्या करें |
|---|---|---|---|
| 401 | `unauthenticated` | Key नहीं है, गलत लिखी है या revoke हो चुकी है | पूरी key के साथ `Authorization: Bearer msk_…` भेजें। Revoke हुई हो तो नई key बनाएँ |
| 403 | `insufficient_scope` | Key के पास इस request का scope नहीं है | उस scope वाली key बनाएँ ([API keys](/docs/api-keys)) |
| 403 | `plan_feature_missing` | आपके प्लान में API access नहीं है | प्लान upgrade करें ([प्लान और बिलिंग](/docs/billing-plans)) |
| 403 | `workspace_suspended` | Workspace suspend है | Support से संपर्क करें |
| 403 | `forbidden` | यह काम करने की अनुमति नहीं है | Request जाँचें; चलना चाहिए तो support से बात करें |

### Limit के errors

| Status | Code | मतलब | क्या करें |
|---|---|---|---|
| 429 | `rate_limited` | Key ने इस मिनट अपनी **Requests per minute** से ज़्यादा calls कीं | `Retry-After` header में लिखे सेकंड रुकें, फिर दोबारा भेजें। या नई key पर limit बढ़ाएँ |
| 429 | `too_many_requests` | आपके server से एक मिनट में 30 से ज़्यादा गलत key वाली कोशिशें | Key ठीक करें, एक मिनट रुकें |
| 429 | `monthly_limit_reached` | इस महीने की प्लान वाली API calls खत्म | अगले महीने तक रुकें या upgrade करें |

हर सफल जवाब में `X-RateLimit-Limit` और `X-RateLimit-Remaining` headers होते हैं, ताकि आपका सॉफ़्टवेयर limit से पहले धीमा हो सके।

### Request के errors

| Status | Code | मतलब | क्या करें |
|---|---|---|---|
| 422 | `validation_failed` | कोई फ़ील्ड नहीं है या गलत है (जैसे गलत फ़ोन नंबर) | `details` पढ़ें और वे फ़ील्ड ठीक करें |
| 404 | `not_found` | ID (नंबर, कॉन्टैक्ट, template, flow…) या पता इस workspace में नहीं है | ID और path जाँचें |
| 405 | `method_not_allowed` | गलत method, जैसे `POST` की जगह `GET` | [API documentation](/docs/api) देखें |
| 409 | `duplicate` | इस फ़ोन का कॉन्टैक्ट पहले से है | `GET /contacts?search=…` से ढूँढें और उसे update करें |
| 422 | `contact_limit_reached` | प्लान की कॉन्टैक्ट limit भर गई | पुराने कॉन्टैक्ट हटाएँ या upgrade करें |
| 422 | `empty_audience` | Bulk send या कैंपेन में मैसेज भेजने लायक कोई नहीं | फ़ोन नंबर जाँचें; सब गलत या opt-out हो सकते हैं |

### भेजने के errors (सब 422)

| Code | मतलब | क्या करें |
|---|---|---|
| `opted_out` | ग्राहक ने आपके मैसेज बंद करवा दिए हैं | न भेजें। देखें [Opt-out कॉन्टैक्ट](/docs/opted-out-contacts) |
| `number_not_connected` | आपका WhatsApp नंबर जुड़ा नहीं है | दोबारा जोड़ें ([नंबर डिस्कनेक्ट हो गया](/docs/number-disconnected)) |
| `number_paused` | इस नंबर से भेजना रुका हुआ है | **Numbers** पेज पर नंबर खोलें और **Resume sending** पर क्लिक करें |
| `number_cap_reached` | नंबर अपनी घंटे या दिन की मैसेज सीमा तक पहुँच गया | रुकें, या दूसरे नंबर से भेजें |
| `monthly_message_limit` | इस महीने के प्लान वाले मैसेज खत्म | Upgrade करें या अगले महीने तक रुकें ([Limits कैसे काम करती हैं](/docs/how-limits-work)) |
| `plan_expired` | प्लान खत्म हो गया, इसलिए भेजना रुका है | प्लान renew करें |
| `sending_suspended` | Platform ने इस workspace का भेजना रोक दिया है | Support से संपर्क करें |
| `throttled` | थोड़ी देर के लिए भेजना सीमित है | बाद में कोशिश करें |
| `whatsapp_rejected` | WhatsApp ने मैसेज मना कर दिया | नंबर और content जाँचें; देखें [मैसेज फ़ेल हुआ](/docs/message-failed) |

### Idempotency के errors

| Status | Code | मतलब | क्या करें |
|---|---|---|---|
| 409 | `idempotency_key_reused` | वही `Idempotency-Key` अलग body के साथ भेजी | हर नए मैसेज के लिए नई key लें |
| 409 | `idempotency_in_progress` | इस key वाली पहली request अभी चल रही है | कुछ सेकंड रुककर दोबारा भेजें |
| 422 | `invalid_idempotency_key` | Key 100 अक्षर से लंबी है | छोटी key लें |

### Server के errors

| Status | Code | मतलब | क्या करें |
|---|---|---|---|
| 500 | `server_error` | हमारी तरफ़ कुछ गड़बड़ हुई | थोड़ा रुककर उसी `Idempotency-Key` के साथ दोबारा भेजें। बार-बार हो तो support से बात करें |
| अन्य | `http_error` | कोई और HTTP समस्या | `message` पढ़ें |

## जाँचें कि काम हुआ

- ठीक करने के बाद वही request `200`, `201` या `202` लौटाती है।
- **Request log** में नई call हरे status के साथ, बिना error code के दिखती है।

## टिप्स और आम गलतियाँ

- सिर्फ़ `429` और `500` errors दोबारा भेजें, और बीच में रुकें। `4xx` error को बिना कुछ बदले दोबारा भेजने पर वही error आएगा।
- `POST` request में हमेशा `Idempotency-Key` भेजें, ताकि retry से मैसेज कभी दो बार न जाए।
- फ़ोन नंबर में country code चाहिए: `+919876543210` या `919876543210`।

> [!WARNING]
> `opted_out` को कभी दूसरे नंबर या किसी तरकीब से दोबारा न भेजें। ग्राहक ने मना किया है। फिर भी भेजने पर report और बैन होते हैं।

## आगे क्या

- [API से WhatsApp मैसेज भेजें](/docs/send-api)
- [API key बनाएँ और संभालें](/docs/api-keys)
- पूरा reference: [API documentation](/docs/api)
