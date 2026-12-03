---
title: Welcome और away मैसेज
summary: नए ग्राहकों का स्वागत करें और बंद होने या छुट्टी पर होने की जानकारी दें।
keywords: स्वागत मैसेज, welcome message, away message, दुकान बंद, छुट्टी, holiday mode, vacation, ऑटो रिप्लाई, after hours, greeting
---

## यह क्या करता है

हर WhatsApp नंबर पर पहली बार आने वालों के लिए **welcome मैसेज**, बंद समय के लिए **away मैसेज** और छुट्टी के दिनों के लिए **holiday मैसेज** हो सकता है।
उदाहरण: Patel Sweets नए ग्राहकों को "Namaste! Welcome to Patel Sweets" भेजता है, और रात 8 बजे के बाद "We open at 9 AM"।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए।
- आपके खुलने के घंटे। देखें [Business hours सेट करें](/docs/business-hours)।

## स्टेप्स

1. **Automation** खोलें और **Welcome & away** टैब पर क्लिक करें।
2. एक से ज़्यादा नंबर हों तो **Number** लिस्ट में नंबर चुनें। हर नंबर की अपनी सेटिंग होती है।

### Welcome मैसेज

3. **Welcome message** का switch चालू करें।

   ![Welcome & away टैब, Welcome message switch चालू](/docs/img/automation/welcome-message.webp)

4. **Write a message** रहने दें और स्वागत लिखें, या लिस्ट से कोई **Template: …** चुनें।
   उदाहरण: `{{greeting}} {{first_name|there}}! Welcome to {{business_name}}.` ("{{greeting}}" अपने-आप Good morning, Good afternoon या Good evening बन जाता है।)

### Away मैसेज

5. **Away message (outside business hours)** का switch चालू करें।
6. उसी कार्ड में अपने दिन और घंटे जाँचें। देखें [Business hours सेट करें](/docs/business-hours)।
7. Away टेक्स्ट लिखें, जैसे "Thanks {{first_name|there}}! We open at 9 AM and will reply then."
8. **Send at most once per person every (minutes)** में लिमिट रखें। पहले से 120 मिनट है।

### Holiday mode

9. त्योहार या छुट्टी से पहले **Holiday mode** चालू करें।
10. Holiday मैसेज लिखें।
11. **Until (inclusive)** में छुट्टी का आखिरी दिन चुनें। खाली छोड़ें तो holiday mode तब तक चालू रहेगा जब तक आप बंद न करें।

### सेव करें

12. नीचे **Save automatic replies** क्लिक करें।

## जाँचें कि काम हुआ

- "saved" की सूचना दिखती है।
- **Keyword replies** टैब में **Test it** में **A new contact's first message** चुनकर welcome टेक्स्ट देखें। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- Welcome मैसेज सिर्फ़ एक बार जाता है, इस नंबर पर किसी के सबसे पहले मैसेज पर।
- Holiday मैसेज आपकी चुनी तारीख तक away मैसेज की जगह जाता है। हर व्यक्ति को 12 घंटे में ज़्यादा से ज़्यादा एक बार।
- Keyword rules और chatbot flows पहले चलते हैं। किसी rule में **Don't run other rules after this one** चालू है तो उस मैसेज के लिए welcome या away नहीं जाता।
- नंबर पर **AI auto-reply** चालू हो तो वो welcome और away मैसेज की जगह ले लेता है। देखें [AI से ग्राहकों को जवाब दिलाएँ](/docs/ai-replies)।
- Opt-out कर चुके लोगों को ये मैसेज कभी नहीं जाते। देखें [Opt-out और सहमति](/docs/opt-out)।
- कुछ बदलने तक **Save automatic replies** बटन ग्रे रहता है।

> [!WARNING]
> ये मैसेज छोटे और दोस्ताना रखें, और "once per person" वाली लिमिट रखें। जो नंबर सबको एक ही ऑटो-टेक्स्ट बार-बार भेजता है, वो WhatsApp को spam लगता है। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Business hours सेट करें](/docs/business-hours)
- [Missed call पर अपने-आप जवाब](/docs/missed-call-reply)
- [अपने rules टेस्ट करें](/docs/test-rules)
