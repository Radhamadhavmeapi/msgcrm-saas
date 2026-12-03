---
title: Business hours सेट करें
summary: :app को बताएँ आप कब खुले हैं, ताकि away मैसेज, rules और flows समय समझें।
keywords: business hours, खुलने का समय, दुकान का समय, dukaan ka time, office time, time zone, बंद, खुला, timings, working hours
---

## यह क्या करता है

**Business hours** हफ़्ते के हर दिन के आपके खुलने का समय है। :app इससे जानता है कि अभी आप खुले हैं या बंद।
उदाहरण: Patel Sweets सोमवार से शनिवार सुबह 9 से रात 8 बजे तक खुला है, और रविवार बंद।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए।

## स्टेप्स

1. **Automation** खोलें और **Welcome & away** टैब पर क्लिक करें।
2. एक से ज़्यादा नंबर हों तो **Number** लिस्ट में नंबर चुनें। घंटे हर नंबर के अलग होते हैं।
3. **Away message (outside business hours)** कार्ड ढूँढें। हफ़्ते के दिन वहीं लिखे हैं।

   ![Business hours की लिस्ट, हर दिन का switch, खुलने और बंद होने का समय](/docs/img/automation/business-hours.webp)

4. हर दिन के लिए switch लगाएँ: चालू मतलब खुला, बंद मतलब **Closed**।
5. खुले दिन के लिए खुलने का समय (पहला बॉक्स) और बंद होने का समय (दूसरा बॉक्स) डालें।
6. **Time zone** जाँचें। भारत के लिए `Asia/Kolkata` है।
7. नीचे **Save automatic replies** क्लिक करें।

Business hours के लिए away मैसेज चालू करना ज़रूरी नहीं। घंटे अपने-आप में काम करते हैं।

### कौन-कौन से फ़ीचर business hours इस्तेमाल करते हैं

- **Away मैसेज**: सिर्फ़ बंद समय में जाता है। देखें [Welcome और away मैसेज](/docs/welcome-away)।
- **Rule की शर्तें**: rule के IF हिस्से में **During business hours** और **Outside business hours**। देखें [When, If और Then से rule बनाएँ](/docs/rule-builder)।
- **Chatbot flows**: **Condition** स्टेप **Business hours** (**we are open** / **we are closed**) जाँच सकता है। देखें [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)।

Campaigns ये घंटे इस्तेमाल नहीं करते। Campaign की अपनी सेटिंग है, **Only send during these hours**। देखें [Campaign की स्पीड और सुरक्षित भेजना](/docs/campaign-speed)।

## जाँचें कि काम हुआ

- सेव के बाद "saved" की सूचना दिखती है।
- बंद समय में **Keyword replies** टैब पर **Test it** इस्तेमाल करें। Away मैसेज चालू है तो नतीजे में **Away message** दिखेगा। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- नए नंबर में पहले से सोमवार-शुक्रवार 9:00–19:00, शनिवार 10:00–17:00 और रविवार बंद होता है। इसे अपने असली समय से बदलें।
- दिखाए गए घंटे सही हों तब भी कम से कम एक बार **Save automatic replies** क्लिक करें। तब तक chatbot flows नंबर को हमेशा खुला मानते हैं।
- बंद दिन को चालू करने पर समय 09:00–18:00 से शुरू होता है। ज़रूरत हो तो बदलें।
- आधी रात के बाद तक खुले हैं? बंद होने का समय खुलने के समय से पहले रखें, जैसे 18:00 से 02:00।
- एक दिन में सिर्फ़ एक समय-स्लॉट। लंच ब्रेक के लिए मैसेज वाला keyword rule इस्तेमाल करें।
- गलत time zone से सब खिसक जाता है। दिन में away मैसेज जा रहे हों तो पहले **Time zone** जाँचें।
- त्योहार और छुट्टी के लिए घंटे बदलने की जगह **Holiday mode** लगाएँ। देखें [Welcome और away मैसेज](/docs/welcome-away)।

## आगे क्या

- [Welcome और away मैसेज](/docs/welcome-away)
- [When, If और Then से rule बनाएँ](/docs/rule-builder)
- [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)
