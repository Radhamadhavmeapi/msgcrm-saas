---
title: Playground में API आज़माएँ
summary: :app के अंदर से असली API request भेजें, जवाब देखें और तैयार कोड कॉपी करें।
keywords: playground, प्लेग्राउंड, api test, api आज़माएँ, request log, curl, sample code, endpoint, response, जवाब, debug
---

## यह क्या करता है

**Playground** में आप बिना कोड लिखे API आज़मा सकते हैं। एक request चुनें, बटन दबाएँ और देखें कि API क्या जवाब देता है।
यह वही request कोड के रूप में भी दिखाता है (cURL, PHP, Node.js, Python), ताकि आपका डेवलपर कॉपी कर सके।

उदाहरण: वेबसाइट जोड़ने से पहले Sharma Traders playground खोलकर `GET /me` चलाते हैं, ताकि पता चले कि नई key काम कर रही है।

## शुरू करने से पहले

- कम से कम एक active API key: [API key बनाएँ और संभालें](/docs/api-keys)।
- मैसेज भेजकर टेस्ट करने के लिए जुड़ा हुआ नंबर: [अपना नंबर जोड़ें](/docs/connect-qr)।

## स्टेप्स

1. **Developer** पर जाएँ और **Playground** टैब पर क्लिक करें।
2. बाईं तरफ़ एक request पर क्लिक करें। हर request में एक method होता है (जैसे `GET` = पढ़ना, `POST` = बनाना या भेजना) और एक path (जैसे `/messages`)। शुरुआत `GET /me` से करें।

   ![Playground टैब: बाईं ओर request की लिस्ट, API key और Number बॉक्स, Send request बटन हाइलाइट किया हुआ](/docs-img/developers/playground.webp)

3. **API key** में टेस्ट के लिए key चुनें। Playground उसी key के scopes और limits इस्तेमाल करता है।
4. **Number** में WhatsApp नंबर चुनें। उसकी ID (`#1`, `#2`… जैसी) अपने-आप भर जाती है।
5. अगर request को कोई ID चाहिए, जैसे `{contact}`, तो उस नाम वाले बॉक्स में डालें।
6. `GET` request में **Query string (optional)** में filter जोड़ सकते हैं, जैसे `search=asha&per_page=10`।
7. `POST` और `PATCH` request में **JSON body** का उदाहरण देखें। फ़ोन नंबर और टेक्स्ट को अपनी टेस्ट वैल्यू से बदलें।
8. **Send request** पर क्लिक करें।
9. नीचे जवाब पढ़ें: हरा `HTTP 200` या `HTTP 201` मतलब सफल। लाल मतलब error; body में कारण लिखा होता है।
10. जवाब के नीचे **cURL**, **PHP**, **Node.js** या **Python** चुनें और वही request कोड में देखें। इसे डेवलपर के लिए कॉपी करें।

    ![Playground के नीचे cURL, PHP, Node.js और Python कोड के टैब](/docs-img/developers/playground-code.webp)

> [!WARNING]
> Playground की request असली होती हैं। `POST /messages` सच में WhatsApp मैसेज भेजता है, और कॉन्टैक्ट के बदलाव सच में होते हैं। सिर्फ़ अपने नंबर पर टेस्ट करें। बहुत लोगों को मैसेज भेजने के लिए playground कभी न चलाएँ।

### Request log में हर call देखें

1. **Request log** टैब पर क्लिक करें।
2. हर लाइन में **When**, **Key**, **Request**, **Status**, **Time** और **Source** (`Playground` या `API`) दिखता है।
3. सिर्फ़ एक key की calls देखने के लिए ऊपर उसके नाम पर क्लिक करें। सब देखने के लिए **All keys** पर क्लिक करें।

   ![Request log टैब: calls, उनके status code, error code और समय](/docs-img/developers/request-log.webp)

## जाँचें कि काम हुआ

- `GET /me` पर `HTTP 200` आता है, जिसमें आपके workspace का नाम, प्लान, इस्तेमाल और key के scopes होते हैं।
- यह call **Request log** में source **Playground** के साथ दिखती है।

## टिप्स और आम गलतियाँ

- अगर **This key lacks the "…" scope: the API will answer 403.** दिखे, तो दूसरी key चुनें या उस scope वाली नई key बनाएँ।
- कोड sample में key `msk_…_…` दिखती है। इसे key बनाते समय कॉपी की गई पूरी key से बदलें। :app पूरी key दोबारा नहीं दिखा सकता।
- अगर कोई `{…}` ID खाली है या JSON body में गलती है (**Body is not valid JSON.**), तो **Send request** ग्रे रहता है।
- Playground की calls key की प्रति-मिनट limit और महीने की API calls में गिनी जाती हैं।
- Request log हर key की सबसे नई 100 calls रखता है।

## आगे क्या

- [API से WhatsApp मैसेज भेजें](/docs/send-api)
- [API errors समझें](/docs/api-errors)
- पूरा reference: [API documentation](/docs/api)
