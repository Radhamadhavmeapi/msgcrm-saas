---
title: ग्रुप में स्वागत, मॉडरेशन और ऑटो-रिप्लाई
summary: नए मेंबर का स्वागत करें, spam और links हटाएँ, और ग्रुप में आम सवालों के जवाब अपने-आप दें।
keywords: ग्रुप welcome, स्वागत मैसेज, moderation, मॉडरेशन, spam, स्पैम, link हटाएँ, मेंबर हटाएँ, warning, ग्रुप ऑटो रिप्लाई, ग्रुप बॉट, admin
---

## यह क्या करता है

Group automation WhatsApp ग्रुप में तीन काम करता है: नए मेंबर का स्वागत, आपके keyword rules से जवाब, और spam हटाना।
मॉडरेशन सिर्फ़ वहीं चलता है जहाँ आपका नंबर ग्रुप का admin है।

उदाहरण: Patel Sweets का "Sweet Lovers" ग्रुप है। नए मेंबर को "Welcome @Priya 👋" मिलता है, और दूसरी दुकानों के links अपने-आप डिलीट हो जाते हैं।

## शुरू करने से पहले

- आपके ग्रुप लोड हों: [अपने WhatsApp ग्रुप संभालें](/docs/groups)।
- मॉडरेशन के लिए फ़ोन के WhatsApp में अपने जुड़े नंबर को ग्रुप का admin बनाएँ।
- ऑटो-रिप्लाई के लिए पहले keyword rules बनाएँ: [Keyword replies](/docs/keyword-replies)।

## स्टेप्स

1. **Groups** में जाएँ और ग्रुप कार्ड पर क्लिक करें।
2. **Automation** टैब पर क्लिक करें।

   ![ग्रुप का Automation टैब: Welcome new members, Keyword auto-replies और Moderation](/docs/img/numbers/group-automation.webp)

### नए मेंबर का स्वागत

1. **Welcome new members** चालू करें।
2. स्वागत मैसेज लिखें। ये खाली जगहें इस्तेमाल करें:
   - **{{members}}**: जॉइन करने वालों को @mention करता है।
   - **{{group}}**: ग्रुप का नाम।
   - **{{count}}**: कितने लोग जुड़े।
3. उदाहरण: "Welcome {{members}} 👋 कृपया ग्रुप का विवरण पढ़ें और अच्छे से बात करें।"

### Keyword ऑटो-रिप्लाई

1. **Keyword auto-replies in this group** चालू करें।
2. Automation वाले आपके keyword rules अब इस ग्रुप में भी जवाब देंगे।

### मॉडरेशन

1. **Moderation** चालू करें।
2. links हटाने के लिए **Delete messages with links** चालू करें। **Allowed domains** में वे साइट लिखें जो ठीक हैं, जैसे "patelsweets.in, youtube.com"।
3. **Spam words: warn, then remove** चालू करें। रोकने वाले शब्द कॉमा से अलग करके लिखें, जैसे "earn money, crypto, loan offer"।
4. **Warnings before removal** सेट करें (1 से 5)।
5. चाहें तो warning मैसेज बदलें।

### सेव करें

1. **Save** पर क्लिक करें।

## जाँचें कि काम हुआ

- टेस्ट के लिए कोई जॉइन करे तो ग्रुप में स्वागत मैसेज आता है।
- **Analytics** टैब में **Joins and leaves** और **Moderation log** (डिलीट मैसेज, warnings, हटाए गए लोग) दिखते हैं।
- स्वागत, मॉडरेशन या ऑटो-रिप्लाई चालू हो तो ग्रुप कार्ड पर छोटे आइकन दिखते हैं।

## टिप्स और आम गलतियाँ

- 20 सेकंड के अंदर जुड़ने वाले लोगों को एक ही स्वागत मैसेज मिलता है।
- हर keyword rule एक ग्रुप में 5 मिनट में ज़्यादा से ज़्यादा एक बार जवाब देता है, ताकि बॉट चैट न भर दे।
- ग्रुप admins पर मॉडरेशन कभी नहीं चलता।
- Moderation धुंधला (बंद) दिख रहा है? आपका नंबर उस ग्रुप का admin नहीं है।
- Allowed domain के subdomain भी चलते हैं (जैसे shop.patelsweets.in)।
- Warning मैसेज में {{member}} वह व्यक्ति है, {{reason}} कारण है, {{count}} और {{max}} warning की गिनती है।

> [!WARNING]
> स्वागत मैसेज और ऑटो-रिप्लाई आपके नंबर से जाते हैं। बहुत भीड़ वाले ग्रुप में इन्हें छोटा रखें ताकि आपका नंबर बहुत ज़्यादा मैसेज न भेजे।

## आगे क्या

- [Keyword replies](/docs/keyword-replies)
- [अपने WhatsApp ग्रुप संभालें](/docs/groups)
- [बैन से कैसे बचें](/docs/ban-safety)
