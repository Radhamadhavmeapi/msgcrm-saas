---
title: Opt-out, opt-in और सहमति
summary: STOP कैसे काम करता है, :app में "opted out" का क्या मतलब है, और सहमति कैसे दर्ज करें।
keywords: opt out, opt-in, stop, unsubscribe, start, subscribe, सहमति, consent, मैसेज बंद, band karo, mat bhejo, permission, opted out, dnd
---

## यह क्या करता है

**Opt-out** मतलब ग्राहक ने कहा "मुझे मैसेज मत भेजो"। **Opt-in** मतलब उसने मैसेज पाने की सहमति दी। :app हर contact के लिए दोनों याद रखता है, और opt-out कर चुके लोगों को कभी मैसेज नहीं भेजता।
उदाहरण: एक ग्राहक Patel Sweets के ऑफ़र पर STOP लिखता है। उसके बाद campaigns और ऑटो-रिप्लाई उसे अपने-आप छोड़ देते हैं।

## शुरू करने से पहले

- कुछ नहीं। Opt-out पहले दिन से काम करता है।
- हाथ से सहमति बदलने के लिए आपको Contacts की पहुँच चाहिए। देखें [Contact की प्रोफ़ाइल](/docs/contact-profile)।

## स्टेप्स

### ग्राहक opt-out और वापस opt-in कैसे करते हैं

1. ग्राहक पूरा मैसेज सिर्फ़ **STOP** या **UNSUBSCRIBE** भेजे (छोटे या बड़े अक्षर)। वो तुरंत opt-out हो जाता है।
2. बाद में वो **START** या **SUBSCRIBE** भेजे तो फिर से opt-in हो जाता है।
3. ये शब्द platform admin सबके लिए तय करता है। आप इन्हें बदल नहीं सकते, पर rule से अपने शब्द जोड़ सकते हैं (अगला हिस्सा)।

### अपने opt-out शब्द जोड़ें

4. **Automation** खोलें, **Recipes** टैब पर जाएँ और **Opt-out words** पर **Use recipe** क्लिक करें।
5. शब्द जाँचें, जैसे `band karo, mat bhejo, no more messages, unsubscribe me`, और ग्राहक जो और शब्द लिखते हैं वो जोड़ें।
6. **Save rule** क्लिक करें। इनमें से कोई शब्द लिखने वाला opt-out हो जाएगा। देखें [तैयार रेसिपी से शुरू करें](/docs/automation-recipes)।

### लोगों को बताएँ कि मैसेज कैसे बंद करें

7. Campaigns और templates में variable `{{opt_out_text}}` डालें (variables लिस्ट में **Opt-out text** नाम से)। यह "Reply STOP to unsubscribe" बन जाता है।

### हाथ से contact को opt-out या opt-in करें

8. **Contacts** खोलें और contact के नाम पर क्लिक करें।
9. **Consent** कार्ड ढूँढें। इसमें लिखा है कि उन्होंने कब और कैसे opt-in या opt-out किया।

   ![Contact प्रोफ़ाइल पर Consent कार्ड, Opt out और Record opt-in बटन के साथ](/docs/img/automation/opt-out-consent.webp)

10. उन्होंने रुकने को कहा हो (फ़ोन पर, दुकान पर, ईमेल से) तो **Opt out** क्लिक करें।
11. उन्होंने मैसेज पाने की हामी भरी हो, जैसे दुकान के काउंटर पर, तो **Record opt-in** क्लिक करें।
12. **Opt back in** तभी क्लिक करें जब opt-out कर चुके व्यक्ति ने खुद फिर से मैसेज माँगे हों। :app पुष्टि माँगता है।
13. कई contacts एक साथ: **Contacts** लिस्ट में उन्हें टिक करें और bulk मेन्यू में **Opt out** या **Mark opted in** चुनें।

### "Opted out" का हर जगह मतलब

- **Contacts**: लाल **Opted out** बैज। लिस्ट में **Opted out** फ़िल्टर और गिनती है।
- **Campaigns और Quick Send**: opt-out वाले छोड़ दिए जाते हैं और रिपोर्ट में "Opted out" दिखते हैं। देखें [Campaign चलाएँ](/docs/campaigns)।
- **Schedules और birthday wishes**: छोड़ दिए जाते हैं। देखें [Scheduled मैसेज और birthday wishes](/docs/schedules-birthdays)।
- **Automation**: कोई keyword reply, welcome, away, AI या flow जवाब नहीं, और missed-call जवाब भी नहीं।
- **Live Chat**: जवाब रुक जाते हैं, संदेश दिखता है "This contact opted out. Replies are blocked until they are opted back in."।
- **Pipeline के मैसेज और API**: उस contact के लिए मना हो जाते हैं।
- **Import**: opt-out कर चुके contacts opt-out ही रहते हैं, चाहे फ़ाइल में कुछ भी लिखा हो।
- **Duplicates merge**: merge के बाद भी opt-out बना रहता है।
- **Number health**: एक हफ़्ते में कई लोग opt-out करें (3 या ज़्यादा, या भेजे गए का 2%) तो चेतावनी मिलती है। देखें [Number health](/docs/number-health)।

## जाँचें कि काम हुआ

- Contacts लिस्ट और प्रोफ़ाइल पर contact के आगे **Opted out** दिखता है।
- Automation पेज पर **Test it** कहता है "This contact has opted out, so no automation replies to them."। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- STOP पूरा मैसेज होना चाहिए। "Please stop" से अपने-आप opt-out नहीं होता। ऐसे वाक्य **Opt-out words** रेसिपी से जोड़ें।
- START सिर्फ़ उन्हीं पर काम करता है जिन्होंने STOP जैसा शब्द भेजकर opt-out किया था। अगर आपने या किसी rule ने opt-out किया है, तो उनकी प्रोफ़ाइल से वापस opt-in करें, और सिर्फ़ तब जब उन्होंने कहा हो।
- Rule का action **Mark as opted in** सिर्फ़ सहमति दर्ज करता है। यह opt-out को नहीं हटाता।
- Bulk मेन्यू का **Mark opted in** हर टिक किए contact का opt-out हटा देता है। इसे बहुत सावधानी से इस्तेमाल करें।
- सहमति कहाँ से मिली, लिखकर रखें: फ़ॉर्म, दुकान, खरीदारी। देखें [Chat forms से leads पाएँ](/docs/chat-forms)।

> [!WARNING]
> STOP का सम्मान करना आपके नंबर को बचाता है। जो लोग आपके मैसेज बंद नहीं कर पाते, वो WhatsApp में "Block" और "Report" दबाते हैं, और बहुत रिपोर्ट से नंबर बैन हो सकता है।
> - सिर्फ़ उन्हें मैसेज करें जिन्होंने सहमति दी है। नंबरों की लिस्ट कभी खरीदें या कहीं से न उठाएँ।
> - हर प्रमोशनल मैसेज में `{{opt_out_text}}` डालें।
> - किसी को उसकी साफ़ माँग के बिना कभी वापस opt-in न करें।
> - Opt-out बढ़ें तो धीमे हो जाएँ: कम मैसेज, सही समय, ज़्यादा काम की बात।
> देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [कुछ contacts opted out क्यों हैं](/docs/opted-out-contacts)
- [WhatsApp बैन से बचें](/docs/ban-safety)
- [Campaign चलाएँ](/docs/campaigns)
