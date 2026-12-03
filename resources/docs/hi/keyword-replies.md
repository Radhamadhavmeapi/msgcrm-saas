---
title: Keyword replies सेट करें
summary: ग्राहक के मैसेज में "price" या "menu" जैसे शब्द हों तो अपने-आप जवाब भेजें।
keywords: कीवर्ड, keyword, ऑटो रिप्लाई, auto reply, अपने आप जवाब, price, menu, rule, chatbot, rules का क्रम
---

## यह क्या करता है

**Keyword reply** एक rule है: मैसेज में कुछ खास शब्द हों तो :app आपकी तरफ़ से जवाब देता है। यह दिन-रात, आपके चुने हर नंबर पर काम करता है।
उदाहरण: Patel Sweets "menu" पर मिठाइयों का menu भेजता है, और "price" या "kitna" पर price list।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए।
- चाहें तो: menu या price list वाला एक template। देखें [Template लिखें](/docs/templates)।

## स्टेप्स

1. बाएँ मेन्यू में **Automation** पर क्लिक करें। **Keyword replies** टैब खुलता है।

   ![Keyword replies टैब, rules की लिस्ट और New rule बटन के साथ](/docs-img/automation/keyword-list.webp)

2. **New rule** पर क्लिक करें।
3. **Rule name** में ऐसा नाम लिखें जो सिर्फ़ आपको दिखेगा, जैसे "Menu"।
4. **WHEN** के नीचे **A message has keywords** पर क्लिक करें।
5. **The message** में चुनें कि शब्द कैसे मिलें:
   - **contains**: शब्द मैसेज में कहीं भी हो।
   - **is exactly**: पूरा मैसेज सिर्फ़ यही शब्द हो।
   - **starts with**: मैसेज इसी शब्द से शुरू हो।
6. **Any of these words** में शब्द comma लगाकर लिखें, जैसे `menu, catalog, list`। छोटे-बड़े अक्षर से फ़र्क नहीं पड़ता।

   ![Rule builder का WHEN हिस्सा, कीवर्ड लिखे हुए](/docs-img/automation/keyword-when.webp)

7. **THEN** के नीचे मैसेज बॉक्स में जवाब लिखें। आप **variables** (अपने-आप भरने वाली खाली जगह) डाल सकते हैं, जैसे `{{first_name|there}}`: ग्राहक का पहला नाम, नाम न पता हो तो "there"।
8. Template भेजना हो तो **Add action** क्लिक करें, **Reply with a template** चुनें और template चुनें। खाली टेक्स्ट रिप्लाई को उसके bin आइकन से हटा दें।
9. **Reply only once every** में लिमिट रखें, जैसे **Once every 6 hours**।
10. **Save rule** पर क्लिक करें।

### Rules का क्रम बदलें

1. Rules लिस्ट में ऊपर से चलते हैं। कार्ड को उसके हैंडल से खींचकर ऊपर-नीचे करें।
2. या कार्ड पर **⋯** बटन क्लिक करके **Move up** या **Move down** चुनें।

### Rule बंद करें, कॉपी करें या हटाएँ

1. कार्ड के switch से rule बंद या चालू करें।
2. **⋯** क्लिक करके **Edit**, **Duplicate** या **Delete** चुनें। कॉपी बंद हालत में, असली rule के ठीक नीचे बनती है।

## जाँचें कि काम हुआ

- कार्ड पर आपका rule एक आसान वाक्य में दिखता है, जैसे: When a message is exactly "menu", reply "…"।
- कार्ड बताता है कि 7 दिन में rule कितनी बार चला और **Last triggered** कब हुआ।
- दाईं ओर **Test it** बॉक्स में बिना कुछ भेजे आज़माएँ। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- "contains" लंबे शब्दों के अंदर भी शब्द ढूँढ लेता है। "rate" से "grateful" भी मैच होगा। "hi" या "menu" जैसे छोटे शब्दों के लिए **is exactly** लें।
- हिंदी और Hinglish स्पेलिंग भी जोड़ें: price, rate, kitna, kitne ka, daam।
- एक rule में 50 शब्द, 10 action और 10 condition तक।
- **Don't run other rules after this one** पहले से चालू रहता है। यह rule चले तो उसके नीचे के rules और welcome या away मैसेज उस मैसेज के लिए नहीं चलते।
- Chatbot flows rules से पहले जवाब देते हैं। किसी flow में वही कीवर्ड है तो flow जीतेगा। देखें [Chatbot flow बनाएँ](/docs/flow-builder)।
- STOP और START हमेशा सबसे पहले, किसी भी rule से पहले संभाले जाते हैं। Opt-out कर चुके लोगों को कभी ऑटो-रिप्लाई नहीं जाता। देखें [Opt-out और सहमति](/docs/opt-out)।
- जवाब 2 से 5 सेकंड के छोटे ठहराव के बाद जाते हैं, ताकि इंसानी लगें।
- **matches a pattern (advanced)** उन तकनीकी लोगों के लिए है जो "regular expressions" (टेक्स्ट पैटर्न) जानते हैं। ज़्यादातर लोगों को इसकी ज़रूरत नहीं पड़ती।

> [!WARNING]
> हर ऑटो-रिप्लाई आपके नंबर से जाता है। **Reply only once every** चालू रखें, ताकि एक ही व्यक्ति को एक ही मैसेज बार-बार न जाए। हर मैसेज पर लंबे या बेचने वाले जवाब न भेजें। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [When, If, Then से rule बनाएँ](/docs/rule-builder)
- [अपने rules टेस्ट करें](/docs/test-rules)
- [तैयार रेसिपी से शुरू करें](/docs/automation-recipes)
