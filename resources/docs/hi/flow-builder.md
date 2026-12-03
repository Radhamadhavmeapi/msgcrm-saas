---
title: Chatbot flow बनाएँ
summary: Menu और सवालों वाली पूरी WhatsApp बातचीत बनाएँ, टेस्ट करें और publish करें।
keywords: chatbot, चैटबॉट, flow, bot, बॉट, flow builder, menu bot, drag and drop, publish, trigger, test mode, versions, analytics
---

## यह क्या करता है

**Chatbot flow** एक पूरी बातचीत है, जो बॉक्स और तीर से बनाई जाती है: menu, सवाल, जवाब और टीम को चैट सौंपना। यह WhatsApp पर अपने-आप चलती है।
उदाहरण: कोई "hi" लिखे तो Patel Sweets का बॉट menu दिखाता है (1. Prices 2. Delivery 3. Talk to a person)।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- बनाने और publish करने के लिए आपको owner या admin होना चाहिए। बाकी लोग देख और टेस्ट कर सकते हैं।
- आपके plan में flow builder होना चाहिए। न हो तो पेज पर "The flow builder is not included in your plan." और **See plans** बटन दिखता है। देखें [Plans और billing](/docs/billing-plans)।
- कंप्यूटर इस्तेमाल करें। फ़ोन पर स्टेप जोड़ने वाली लिस्ट नहीं दिखती।

## स्टेप्स

### Flow बनाएँ

1. बाएँ मेन्यू में **AI & automation** के नीचे **Chatbot flows** क्लिक करें।
2. **New flow** क्लिक करें।

   ![New flow विंडो: नाम का बॉक्स, Blank flow और तैयार flow templates](/docs-img/automation/flow-new-dialog.webp)

3. **Name** लिखें, जैसे "Sweets menu bot"।
4. **Blank flow** या कोई तैयार template चुनें, जैसे **FAQ bot**। देखें [Flow gallery से शुरू करें](/docs/flow-gallery)।
5. **Create and open builder** क्लिक करें।

### स्टेप जोड़ें और जोड़ें

6. कैनवास पर हरा **Start** बॉक्स दिखता है। बाईं ओर **Add a step** के नीचे किसी स्टेप पर क्लिक करें, जैसे **Menu**। वो बीच में आ जाता है।

   ![Flow builder: कैनवास पर स्टेप, बाईं ओर Add a step लिस्ट और दाईं ओर स्टेप की सेटिंग](/docs-img/automation/flow-builder-canvas.webp)

7. नए बॉक्स पर क्लिक करें। दाईं ओर उसकी सेटिंग खुलती है। भरें, जैसे सवाल और विकल्प। देखें [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)।
8. दो बॉक्स जोड़ें: एक बॉक्स के नीचे वाले छोटे बिंदु से खींचकर अगले बॉक्स के ऊपर छोड़ें। एक तीर बन जाता है।
9. **Menu** में हर विकल्प का एक बिंदु होता है, और गलत जवाब के लिए **other**। हर बिंदु को सही अगले स्टेप से जोड़ें।
10. बॉक्स हटाने के लिए उस पर क्लिक करके bin आइकन (**Delete step**) क्लिक करें, या Delete बटन दबाएँ।
11. काम अपने-आप सेव होता है। ऊपर **Draft saved** देखें।

### Flow कब शुरू हो, चुनें

12. **Settings** क्लिक करें।

   ![Flow settings विंडो: trigger, कीवर्ड और talk-to-a-person कीवर्ड](/docs-img/automation/flow-settings.webp)

13. **Start this flow when** में एक चुनें:
    - **A message has a keyword**: फिर **contains**, **is exactly** या **starts with** चुनें और कीवर्ड लिखें, जैसे `hi, hello, menu`।
    - **A new contact writes for the first time**
    - **Any message (when no other flow matches)**
    - **Someone replies to a campaign**: एक campaign या **Any campaign** चुनें।
    - **Someone taps a button / list item**
    - **Your system calls a webhook** (डेवलपर के लिए; सेव के बाद पता दिखता है)।
14. एक से ज़्यादा नंबर हों तो **Only on these numbers (none = all)** में नंबर टिक करें।
15. **"Talk to a person" keyword**: ग्राहक यह शब्द लिखे (पहले से `agent`), तो बॉट रुक जाता है और चैट Live Chat में चली जाती है।
16. **Give up waiting after (minutes)**: ग्राहक इतनी देर (पहले से 60) जवाब न दे तो flow चुपचाप खत्म हो जाता है।
17. **Save settings** क्लिक करें।

### टेस्ट करें

18. **Test** क्लिक करें। दाईं ओर एक चैट पैनल खुलता है।
19. **Start test** क्लिक करें और नीचे बॉक्स में ग्राहक बनकर जवाब दें। फिर से शुरू करने के लिए **Reset** क्लिक करें। कुछ भी भेजा नहीं जाता और कोई contact नहीं बदलता।

   ![Test mode: builder के दाईं ओर बॉट के साथ नकली WhatsApp चैट](/docs-img/automation/flow-test-mode.webp)

### Publish करें

20. **Publish** क्लिक करें। कुछ कमी हो तो लाल नोट बताता है, जैसे "Connect the Start step to the first step."। ठीक करके फिर **Publish** क्लिक करें।
21. बैज **Draft** से **Live** हो जाता है। Flow रोकने के लिए **Pause** और फिर चालू करने के लिए **Turn on** इस्तेमाल करें।

## जाँचें कि काम हुआ

- **Chatbot flows** पर flow कार्ड में **Live**, trigger, और **started**, **finished**, **to team** की गिनती दिखती है।
- दूसरे फ़ोन से कीवर्ड भेजें। बॉट को जवाब देना चाहिए।
- Builder में **Analytics** क्लिक करें, हर बॉक्स पर दिखेगा कितने लोग वहाँ पहुँचे और कितने वहीं रुक गए (↓)।

## टिप्स और आम गलतियाँ

- बदलाव तब तक draft हैं जब तक आप फिर से **Publish** न करें। ग्राहक पिछला publish किया version ही इस्तेमाल करते हैं।
- **Versions** (घड़ी आइकन) से पुराना publish किया version editor में ला सकते हैं। उसे लाइव करने के लिए publish करें।
- Flows keyword rules से पहले जवाब देते हैं। जब कोई flow के अंदर है, तब आपके rules और welcome या away उसे जवाब नहीं देते।
- **Wait** स्टेप के दौरान ग्राहक लिखे तो बॉट उसका जवाब नहीं देता। वो मैसेज आपके keyword rules और टीम संभालते हैं।
- एक flow में 200 स्टेप तक हो सकते हैं। आपका plan flows की गिनती भी सीमित कर सकता है; तब **New flow** बटन ग्रे होता है।
- Test mode में **HTTP request** और **Webhook out** छोड़ दिए जाते हैं, और **AI reply** **no AI** रास्ता लेता है।
- Opt-out कर चुके लोग कभी flow में नहीं जाते। देखें [Opt-out, opt-in और सहमति](/docs/opt-out)।
- Keyword rule के action **Start a chatbot flow** से भी flow शुरू कर सकते हैं। देखें [When, If और Then से rule बनाएँ](/docs/rule-builder)।

> [!WARNING]
> जो बॉट लगातार कई मैसेज भेजते हैं, या इंसान तक पहुँचने नहीं देते, वो ग्राहकों को परेशान करते हैं। Menu छोटे रखें, हमेशा "Talk to a person" विकल्प दें, और ज़रूरत न हो तो **Any message** trigger से बचें। शिकायत और block से नंबर बैन हो सकता है। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)
- [Flow gallery से शुरू करें](/docs/flow-gallery)
- [अपने rules टेस्ट करें](/docs/test-rules)
