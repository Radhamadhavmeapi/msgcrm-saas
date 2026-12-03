---
title: तैयार रेसिपी से शुरू करें
summary: एक रेसिपी चुनें और एक मिनट में ऑटो-रिप्लाई rule तैयार पाएँ।
keywords: रेसिपी, recipe, तैयार rule, ऑटो रिप्लाई, auto reply, price reply, welcome, away, hot lead, review, opt out words, ready made
---

## यह क्या करता है

**रेसिपी** एक तैयार ऑटो-रिप्लाई rule है। आप एक चुनते हैं, rule builder पहले से भरा हुआ खुलता है, आप शब्द बदलते हैं और सेव करते हैं।
उदाहरण: Patel Sweets "Answer price questions" रेसिपी इस्तेमाल करता है। जो भी "rate" या "kitna" लिखता है, उसे तुरंत price list मिल जाती है।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए। Agent सिर्फ़ rules देख सकते हैं। देखें [टीम और रोल](/docs/team-roles)।

## स्टेप्स

1. बाएँ मेन्यू में **AI & automation** के नीचे **Automation** पर क्लिक करें।
2. **Recipes** टैब पर क्लिक करें (या ऊपर **Recipes** बटन पर)।

   ![Automation पेज का Recipes टैब, रेसिपी कार्ड्स के साथ](/docs-img/automation/recipes-gallery.webp)

3. कार्ड पढ़ें। कुल नौ रेसिपी हैं:
   - **Answer price questions**: "price", "rate", "cost", "kitna", "kitne ka" पर आपकी price list भेजता है।
   - **Welcome new contacts**: पहली बार मैसेज करने वालों का स्वागत करता है।
   - **Away after hours**: बताता है कि दुकान बंद है (एक व्यक्ति को 6 घंटे में ज़्यादा से ज़्यादा एक बार)।
   - **Send catalog on "menu"**: कोई सिर्फ़ "menu", "catalog" या "catalogue" लिखे तो आपका पहला template भेजता है।
   - **Tag hot leads**: "buy", "order", "interested", "book", "booking" लिखने वालों पर tag लगाता है और आपको सूचना देता है।
   - **Hand off to a person**: कोई "agent" या "human" माँगे तो चैट टीम मेंबर को देता है और टीम को सूचना भेजता है।
   - **Opt-out words**: "band karo", "mat bhejo" या "no more messages" लिखने वालों को मैसेज भेजना बंद करता है।
   - **Ask for a review**: टीम चैट को resolved करे तो review माँगता है (30 दिन में ज़्यादा से ज़्यादा एक बार)।
   - **Birthday wishes**: rule builder की जगह **Schedules** टैब का birthday हिस्सा खोलता है।
4. जो कार्ड चाहिए उस पर **Use recipe** क्लिक करें।

   ![Answer price questions रेसिपी से खुला, पहले से भरा rule builder](/docs-img/automation/recipes-builder-filled.webp)

5. ऊपर नीले बॉक्स **What this rule does** को पढ़ें। यह rule को एक आसान वाक्य में बताता है।
6. **THEN** के नीचे रिप्लाई का टेक्स्ट बदलें। "• …" वाली लाइनों में अपने असली दाम या जानकारी लिखें।
7. **Any of these words** में शब्द जाँचें। ग्राहक जो स्पेलिंग लिखते हैं, वो भी जोड़ें।
8. **Save rule** पर क्लिक करें।

## जाँचें कि काम हुआ

- आप **Keyword replies** टैब पर पहुँचते हैं। नया rule लिस्ट में सबसे नीचे दिखता है और उसका switch चालू है।
- दाईं ओर **Test it** बॉक्स में "rate kya hai" जैसा मैसेज लिखें और **Run test** क्लिक करें। "Rule … fires" और रिप्लाई दिखना चाहिए। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- रेसिपी आपके पास पहले से मौजूद चीज़ें इस्तेमाल करती है। "Send catalog on menu" आपका पहला template लेता है, "Tag hot leads" वो tag लेता है जिसके नाम में "hot" या "lead" हो, और "Hand off to a person" पहला टीम मेंबर लेता है। सेव करने से पहले ये जाँच लें।
- "Tag hot leads" के लिए पहले एक tag होना चाहिए। देखें [Tags](/docs/tags)।
- बटन ग्रे है तो आप owner या admin नहीं हैं।
- रेसिपी सिर्फ़ शुरुआत है। बाद में हर हिस्सा बदल सकते हैं। देखें [When, If, Then से rule बनाएँ](/docs/rule-builder)।

> [!WARNING]
> ऑटो-रिप्लाई आपके अपने WhatsApp नंबर से जाते हैं। रिप्लाई छोटे और काम के रखें, और "Reply only once every" की लिमिट चालू रखें। कम समय में बहुत सारे एक जैसे मैसेज से नंबर रिपोर्ट या बैन हो सकता है। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Keyword replies सेट करें](/docs/keyword-replies)
- [When, If, Then से rule बनाएँ](/docs/rule-builder)
- [अपने rules टेस्ट करें](/docs/test-rules)
