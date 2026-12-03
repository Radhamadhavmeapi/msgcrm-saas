---
title: API key बनाएँ और संभालें
summary: एक secret key बनाएँ ताकि आपकी वेबसाइट या सॉफ़्टवेयर :app इस्तेमाल कर सके, सिर्फ़ ज़रूरी अनुमति के साथ।
keywords: api key, एपीआई की, टोकन, secret key, bearer, scope, अनुमति, revoke, रद्द करें, developer, डेवलपर, rate limit, msk
---

## यह क्या करता है

**API key** सॉफ़्टवेयर के लिए एक लंबा secret password है, इंसानों के लिए नहीं। आपकी वेबसाइट या ऐप हर request के साथ इसे भेजती है, ताकि :app जान सके कि कौन पूछ रहा है।
हर key के **scopes** (अनुमतियाँ) होते हैं। जैसे, एक key मैसेज भेज सकती है पर कॉन्टैक्ट डिलीट नहीं कर सकती।

उदाहरण: Patel Sweets "Website orders" नाम की key बनाता है, सिर्फ़ `messages.send` scope के साथ। उनकी ऑनलाइन दुकान इससे WhatsApp पर ऑर्डर कन्फ़र्मेशन भेजती है।

## शुरू करने से पहले

- आप workspace के **Owner** या **Admin** हों। Agent और viewer Developer पेज नहीं खोल सकते। देखें [टीम और रोल](/docs/team-roles)।
- आपके प्लान में API access हो। अगर नहीं है, तो पेज पर पीला नोट दिखेगा। देखें [प्लान और बिलिंग](/docs/billing-plans)।
- API से मैसेज भेजने के लिए एक जुड़ा हुआ नंबर चाहिए: [अपना नंबर जोड़ें](/docs/connect-qr)।

## स्टेप्स

1. बाएँ मेनू में **Workspace** के नीचे **Developer** पर क्लिक करें। **API keys** टैब खुलेगा।

   ![Developer पेज का API keys टैब, New key बटन हाइलाइट किया हुआ](/docs/img/developers/api-keys-page.webp)

2. लिस्ट के ऊपर दिखा **Base URL** नोट करें। यही आपका API base URL है। आपके डेवलपर को इसकी ज़रूरत होगी।
3. **New key** पर क्लिक करें।
4. **Name** में लिखें कि key किस काम की है, जैसे `Website orders`।
5. **Scopes** में सिर्फ़ वही टिक करें जो इस सॉफ़्टवेयर को चाहिए (नीचे टेबल देखें)। तीन पहले से टिक होते हैं: `messages.send`, `messages.read` और `numbers.read`।

   ![New API key विंडो: नाम, scope के checkbox और Requests per minute](/docs/img/developers/api-key-new-dialog.webp)

6. **Requests per minute** में `60` रहने दें या 1 से 600 के बीच कोई संख्या डालें। यह एक मिनट में key की ज़्यादा से ज़्यादा calls हैं।
7. **Create key** पर क्लिक करें।
8. **Your new API key** बॉक्स दिखेगा। key के पास वाले copy बटन पर क्लिक करें।
9. Key को किसी सुरक्षित जगह (जैसे password manager) में रखें, या तुरंत अपने डेवलपर को दे दें।

> [!WARNING]
> Key **सिर्फ़ एक बार** दिखती है। :app इसे बदले हुए रूप में रखता है और दोबारा नहीं दिखा सकता। खो जाए तो नई key बनाएँ और पुरानी को revoke करें।

### हर scope क्या करने देता है

| Scope | अनुमति |
|---|---|
| `messages.send` | मैसेज भेजना, एक-एक करके या bulk में |
| `messages.read` | भेजे गए मैसेज का status देखना |
| `numbers.read` | आपके WhatsApp नंबर और उनका status देखना |
| `contacts.read` | कॉन्टैक्ट की लिस्ट देखना और पढ़ना |
| `contacts.write` | कॉन्टैक्ट बनाना, बदलना, डिलीट करना, tag जोड़ना-हटाना |
| `groups` | WhatsApp ग्रुप देखना और ग्रुप में पोस्ट करना |
| `campaigns` | कैंपेन बनाना, शुरू करना और उसकी प्रगति देखना |
| `flows` | किसी फ़ोन नंबर के लिए चैटबॉट flow शुरू करना |

### Key revoke करें

**Revoke** का मतलब है key को हमेशा के लिए बंद करना।

1. **API keys** टैब पर लिस्ट में key ढूँढें।
2. उसकी लाइन में **Revoke** पर क्लिक करें।

   ![लिस्ट में एक key: उसके scopes, इस्तेमाल की जानकारी और Revoke बटन हाइलाइट किया हुआ](/docs/img/developers/api-key-revoke.webp)

3. कन्फ़र्म करें। इस key को इस्तेमाल करने वाला हर ऐप तुरंत काम करना बंद कर देगा।

## जाँचें कि काम हुआ

- Key लिस्ट में दिखेगी: नाम, key की शुरुआत (`msk_…`), scopes और `60 requests/min`।
- सॉफ़्टवेयर के इस्तेमाल के बाद नीचे **last used … from** और एक IP address (कॉल करने वाले कंप्यूटर का इंटरनेट पता) दिखेगा।
- ऊपर **Active keys** की गिनती एक बढ़ जाएगी।
- Revoke की गई key पर लाल **Revoked** badge दिखता है और वह फीकी हो जाती है।

## टिप्स और आम गलतियाँ

- हर वेबसाइट या टूल के लिए अलग key बनाएँ। फिर एक को revoke करने से बाकी नहीं टूटेंगी।
- हर key को कम से कम scopes दें। Scope न हो तो `403 insufficient_scope` error आता है। देखें [API errors](/docs/api-errors)।
- एक workspace में ज़्यादा से ज़्यादा **20 active keys** हो सकती हैं।
- Key को ऐसे वेबसाइट कोड में कभी न डालें जो visitors देख सकें (जैसे browser का JavaScript)। इसे अपने server पर रखें।
- Keys `msk_` से शुरू होती हैं। Key लीक हो जाए (जैसे किसी chat में पोस्ट हो जाए) तो तुरंत revoke करें और नई बनाएँ।

> [!NOTE]
> आपका प्लान हर महीने की API calls सीमित कर सकता है। Developer पेज के ऊपर **API calls this month** बॉक्स बताता है कि कितनी इस्तेमाल हुईं।

## आगे क्या

- [Playground में API आज़माएँ](/docs/api-playground)
- [API से WhatsApp मैसेज भेजें](/docs/send-api)
- पूरा reference: [API documentation](/docs/api)
