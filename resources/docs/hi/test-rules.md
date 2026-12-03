---
title: ग्राहकों से पहले अपने rules टेस्ट करें
summary: "Test it" बॉक्स से देखें कौन सा rule चलेगा और क्या जवाब देगा। कुछ भी भेजा नहीं जाता।
keywords: टेस्ट, test, test it, dry run, rule आज़माएँ, जवाब देखें, कौन सा rule चलेगा, जाँच
---

## यह क्या करता है

**Test it** बॉक्स एक अभ्यास (जिसे "dry run" कहते हैं) है। आप ग्राहक का एक नकली मैसेज लिखते हैं, और :app दिखाता है कि कौन सा flow या rule जवाब देगा और जवाब ठीक-ठीक क्या होगा।
कुछ भी भेजा, सेव या गिना नहीं जाता। उदाहरण: Patel Sweets लाइव करने से पहले "kitna hai?" लिखकर price rule जाँचता है।

## शुरू करने से पहले

- कम से कम एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- कम से कम एक rule। देखें [Keyword replies सेट करें](/docs/keyword-replies)।

## स्टेप्स

1. **Automation** खोलें। **Keyword replies** टैब खुलता है।
2. दाईं ओर **Test it** बॉक्स ढूँढें (फ़ोन पर यह rules के नीचे है)।
3. **Pretend this happened** में चुनें:
   - **A message arrives**: एक आम मैसेज।
   - **A new contact's first message**: किसी नए व्यक्ति का सबसे पहला मैसेज।
   - **The chat is resolved**: टीम चैट बंद करे।
4. **Sample message** में ग्राहक जैसा मैसेज लिखें, जैसे `rate kya hai`।
5. **As contact** में **Unknown contact** या कोई असली contact चुनें। असली contact से नाम वाले variables, tags और stages भी जाँचे जाते हैं।
6. एक से ज़्यादा नंबर हों तो **On number** में नंबर चुनें।
7. **Run test** क्लिक करें।

   ![सैंपल मैसेज के साथ Test it बॉक्स और नतीजा कि कौन सा rule चलेगा](/docs-img/automation/test-it-result.webp)

## जाँचें कि काम हुआ

नतीजे में क्रम से दिखता है:
- **Flow … starts.** अगर कोई chatbot flow पहले जवाब देगा। तब rules नहीं चलते।
- हर मैच होने वाले rule के लिए **Rule "…" fires**, उसके actions और हरे चैट बबल में जवाब।
- कटा हुआ action और उसका कारण, अगर वो छोड़ा जाएगा। जैसे: "Skipped: already replied to this contact recently" या "Skipped: the contact is being opted out"।
- "The last rule stops the others (and welcome / away)." अगर किसी rule में **Don't run other rules after this one** चालू है।
- Rules के बाद जाने वाला **Welcome message**, **Away message**, **Holiday message** या **AI auto-reply**।
- कुछ भी मैच न हो तो "Nothing would reply to this message."।
- Opt-out कर चुके contact के लिए "This contact has opted out, so no automation replies to them."।

## टिप्स और आम गलतियाँ

- टेस्ट आपके सेव किए हुए rules पर चलता है। पहले rule सेव करें, फिर टेस्ट करें।
- Away मैसेज अभी के समय पर निर्भर है। उसे देखने के लिए रात में टेस्ट करें, या अपने घंटे जाँचें। देखें [Business hours सेट करें](/docs/business-hours)।
- गलत स्पेलिंग और Hinglish से भी टेस्ट करें ("prise", "kitne ka"), ताकि पता चले कीवर्ड पकड़ रहे हैं या नहीं।
- कोई नंबर जुड़ा न हो तो **Run test** बटन ग्रे रहता है।
- Chatbot flow को स्टेप-बाय-स्टेप टेस्ट करने के लिए flow builder के अंदर **Test** बटन इस्तेमाल करें। देखें [Chatbot flow बनाएँ](/docs/flow-builder)।

## आगे क्या

- [When, If और Then से rule बनाएँ](/docs/rule-builder)
- [Keyword replies सेट करें](/docs/keyword-replies)
- [Welcome और away मैसेज](/docs/welcome-away)
