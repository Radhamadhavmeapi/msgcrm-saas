---
title: Flow gallery से शुरू करें
summary: तैयार chatbot flow कॉपी करें, टेक्स्ट बदलें और publish करें।
keywords: flow gallery, flow templates, तैयार बॉट, lead capture, faq bot, appointment, अपॉइंटमेंट, order status, feedback, csat, catalog, support ticket, event registration
---

## यह क्या करता है

**Flow gallery** में आम कामों के लिए तैयार chatbot flows हैं। आप एक को draft के रूप में कॉपी करते हैं, अपनी जानकारी भरते हैं और publish करते हैं।
उदाहरण: Iyer Clinic "Appointment booking" कॉपी करता है और समय-स्लॉट अपनी क्लिनिक के घंटों से बदल देता है।

## शुरू करने से पहले

- आपके plan में flow builder होना चाहिए। उसके बिना आप देख सकते हैं, पर flow इस्तेमाल नहीं कर सकते।
- Flow इस्तेमाल करने के लिए आपको workspace का owner या admin होना चाहिए।

## स्टेप्स

### Gallery के flows

| Flow | क्या करता है | किन शब्दों पर शुरू |
|---|---|---|
| **Lead capture** | नाम, ईमेल और ज़रूरत पूछता है, सेव करता है, टीम को सौंपता है। | info, details, enquiry |
| **FAQ bot** | खुलने का समय, पता, delivery और "Talk to a person" वाला menu। | hi, hello, menu, help (ठीक यही) |
| **Appointment booking** | तारीख और समय-स्लॉट (सुबह, दोपहर, शाम) पूछता है, पुष्टि करता है, टीम को सौंपता है। | appointment, book, booking |
| **Order status** | ऑर्डर नंबर पूछता है और HTTP request से आपके सिस्टम में ढूँढता है। | order, status, track |
| **Feedback / CSAT** | 1–5 रेटिंग पूछता है, खुश ग्राहकों को धन्यवाद, नाखुश को टीम के पास। | feedback, review, rate |
| **Catalog menu** | प्रोडक्ट menu: new arrivals, best sellers, आज के ऑफ़र, ऑर्डर करें। | catalog, products, price, rate list |
| **Support ticket** | समस्या का प्रकार और जानकारी पूछता है, ticket नंबर देता है, support को सौंपता है। | support, complaint, problem, issue |
| **Event registration** | नाम, सीटें और session पूछता है, फिर बुकिंग की पुष्टि करता है। | register, event, webinar, workshop |

### Flow कॉपी करें और publish करें

1. **Chatbot flows** खोलें और **Flow gallery** क्लिक करें (या **Templates** → gallery खोलकर **Flows** टैब क्लिक करें)।

   ![Flow gallery, तैयार chatbot flows के कार्ड के साथ](/docs/img/automation/flow-gallery.webp)

2. **Search flows…** में लिखकर ढूँढें, और भाषा लिस्ट में **English** या **हिन्दी** चुनें। हिन्दी चुनने पर flow हिन्दी टेक्स्ट के साथ बनता है।
3. किसी कार्ड पर क्लिक करें। Preview में बातचीत WhatsApp बबल की तरह दिखती है।

   ![Gallery flow का preview, मैसेज और Use flow बटन के साथ](/docs/img/automation/flow-gallery-preview.webp)

4. **Use flow** क्लिक करें। :app एक **Draft** कॉपी बनाकर builder खोलता है।
5. हर बॉक्स पर क्लिक करें और ब्रैकेट वाले नमूना टेक्स्ट, जैसे "(your address here)" या "(product 1 – ₹price)", को अपनी असली जानकारी से बदलें।
6. **Settings** क्लिक करके trigger शब्द जाँचें। आपके keyword rules से टकराएँ तो बदल दें।
7. **Test** और फिर **Start test** क्लिक करें, और हर रास्ता आज़माएँ।
8. **Publish** क्लिक करें।

**Chatbot flows** पेज पर **New flow** क्लिक करने पर भी ये flows चुन सकते हैं।

## जाँचें कि काम हुआ

- Flow **Chatbot flows** पर **Live** बैज के साथ दिखता है।
- दूसरे फ़ोन से उसका कोई trigger शब्द भेजें। बॉट को जवाब देना चाहिए।

## टिप्स और आम गलतियाँ

- इन flows के **Update contact** स्टेप में कोई tag चुना नहीं होता। उन पर क्लिक करके अपने tags चुनें, जैसे "Lead"।
- **Order status** में नमूना पता (example.com) है। अपने डेवलपर से असली ऑर्डर पता लें, या HTTP स्टेप हटा दें। तब तक हर खोज टीम के पास जाएगी।
- "price", "order" या "hi" जैसे शब्द शायद आपके keyword rules में पहले से हैं। Flows पहले जवाब देते हैं, इसलिए उन शब्दों पर rule जवाब देना बंद कर देगा।
- Gallery का flow एक कॉपी है। उसे बदलने से gallery नहीं बदलती।

> [!WARNING]
> Publish से पहले सारा नमूना टेक्स्ट हटाएँ और flow को शुरू से आखिर तक टेस्ट करें। Placeholder या गलत दाम भेजने वाला बॉट ग्राहकों से रिपोर्ट करवाता है। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Chatbot flow बनाएँ](/docs/flow-builder)
- [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)
- [Template gallery इस्तेमाल करें](/docs/template-gallery)
