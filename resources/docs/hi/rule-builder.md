---
title: When, If और Then से rule बनाएँ
summary: Automation rule के तीन हिस्से समझें, तीन पूरे उदाहरणों के साथ।
keywords: rule builder, when if then, trigger, शर्त, condition, action, cooldown, automation rule, tag, stage, assign, notify, webhook, नियम
---

## यह क्या करता है

हर automation rule एक वाक्य है: **WHEN** (जब) कुछ हो, **IF** (अगर) कुछ बातें सच हों, **THEN** (तो) ये काम करो।
उदाहरण: Patel Sweets कहता है "जब कोई 'order' लिखे, अगर उस पर VIP tag है, तो चैट Ramesh को दो और उसे सूचना भेजो।"

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए।
- ज़रूरत हो तो: tags, pipeline stages और टीम मेंबर। देखें [Tags](/docs/tags) और [Pipeline और stages](/docs/pipelines-stages)।

## स्टेप्स

1. **Automation** खोलें और **New rule** क्लिक करें।

   ![WHEN, IF और THEN कार्ड वाला rule builder](/docs-img/automation/rule-builder-dialog.webp)

2. **Rule name** लिखें। यह सिर्फ़ आपको दिखता है।
3. ऊपर **What this rule does** बॉक्स देखते रहें। आप जैसे-जैसे भरते हैं, यह rule को वाक्य में लिखता जाता है। सेव से पहले इसे पढ़ लें।

### 1. WHEN: rule कब शुरू हो

4. चार में से एक चुनें:
   - **A message has keywords**: मैसेज में आपके चुने शब्द हों, जैसे "price"। फिर **contains**, **is exactly** या **starts with** चुनें और शब्द लिखें।
   - **Any message arrives**: हर आने वाला मैसेज।
   - **A new contact writes**: इस नंबर पर किसी का सबसे पहला मैसेज।
   - **A chat is resolved**: आपकी टीम Live Chat में चैट को resolved करे।
5. एक से ज़्यादा नंबर हों तो **On which numbers?** में नंबरों पर टिक करें। कोई टिक न करें तो rule हर नंबर पर चलेगा।

### 2. IF: सिर्फ़ तब जब ये सच हों (वैकल्पिक)

6. **Add condition** क्लिक करें और एक चुनें:
   - **Contact has tag** या **Contact doesn't have tag**, फिर tags पर क्लिक करें।
   - **Contact stage is**, फिर stages पर क्लिक करें।
   - **During business hours** या **Outside business hours**। ये हर नंबर के घंटे इस्तेमाल करते हैं। देखें [Business hours सेट करें](/docs/business-hours)।
7. ज़रूरत हो तो और condition जोड़ें। Rule तभी चलेगा जब सब सच हों।

### 3. THEN: क्या करना है

8. **Add action** क्लिक करें और लिस्ट से चुनें:
   - **Reply with a message**: जवाब लिखें। `{{first_name|there}}` जैसे variables चलते हैं।
   - **Reply with a template**: सेव किया template चुनें।
   - **Start a chatbot flow**: एक flow चुनें। देखें [Chatbot flow बनाएँ](/docs/flow-builder)।
   - **Add a tag**: एक या ज़्यादा tags पर क्लिक करें।
   - **Move to a stage**: एक stage चुनें।
   - **Assign to a team member**: चैट Live Chat में उस व्यक्ति को जाती है।
   - **Notify me**: owners और admins को, या आपके चुने एक व्यक्ति को सूचना भेजता है।
   - **Send to a webhook**: rule का नाम, फ़ोन, contact id और मैसेज किसी दूसरे सिस्टम को भेजता है (तकनीकी लोगों के लिए)।
   - **Opt the contact out**: उन्हें सारे campaigns और ऑटो-रिप्लाई बंद। देखें [Opt-out और सहमति](/docs/opt-out)।
   - **Mark as opted in**: दर्ज करता है कि उन्होंने मैसेज पाने की सहमति दी।
9. क्रम बदलने के लिए ऊपर-नीचे तीर इस्तेमाल करें। Actions ऊपर से नीचे चलते हैं।

### आखिरी सेटिंग

10. **Reply only once every**: **Always reply**, **Once an hour**, **Once every 6 hours**, **Once a day** या **Custom…** (घंटों में) चुनें। यह सिर्फ़ जवाबों और flows को रोकता है। Tags, stages और बाकी actions हर बार चलते हैं।
11. **Don't run other rules after this one**: चालू हो तो इसके नीचे के rules और welcome या away मैसेज उस मैसेज के लिए नहीं चलते।
12. **Rule is on**: बिना हटाए rule रोकना हो तो बंद करें।
13. **Save rule** क्लिक करें।

### पूरे उदाहरण

**उदाहरण 1: Price list, पर बार-बार नहीं**
- WHEN: **A message has keywords**, **contains**: `price, rate, kitna`
- IF: कुछ नहीं
- THEN: **Reply with a message**: "Hi {{first_name|there}}! Kaju katli ₹900/kg, Soan papdi ₹400/kg."
- **Reply only once every**: **Once every 6 hours**
- आसान शब्दों में: दाम पूछने वाले हर व्यक्ति को लिस्ट मिलती है, पर 6 घंटे में एक बार से ज़्यादा नहीं।

**उदाहरण 2: सिर्फ़ नए ग्राहकों के लिए रात का मैसेज**
- WHEN: **Any message arrives**
- IF: **Outside business hours** और **Contact doesn't have tag** "Customer"
- THEN: **Reply with a message**: "Thanks! We open at 9 AM and will reply then." और **Add a tag** "Night lead"
- **Reply only once every**: **Once a day**; **Don't run other rules after this one**: बंद
- आसान शब्दों में: रात में, जिन्होंने अभी तक नहीं खरीदा, उन्हें दिन में एक विनम्र जवाब और एक tag मिलता है, ताकि टीम सुबह फ़ॉलो-अप कर सके।

**उदाहरण 3: VIP ऑर्डर सीधे इंसान के पास**
- WHEN: **A message has keywords**, **contains**: `order, bulk`
- IF: **Contact has tag** "VIP"
- THEN: **Assign to a team member** "Ramesh", फिर **Notify me** "Ramesh", फिर **Move to a stage** "Interested"
- आसान शब्दों में: VIP ऑर्डर की बात करे तो Ramesh को तुरंत चैट और सूचना मिलती है, और contact "Interested" stage में चला जाता है।

## जाँचें कि काम हुआ

- नया rule **Keyword replies** टैब पर अपने वाक्य के साथ दिखता है।
- **Test it** बॉक्स में एक सैंपल मैसेज आज़माएँ। देखें [अपने rules टेस्ट करें](/docs/test-rules)।

## टिप्स और आम गलतियाँ

- क्रम ज़रूरी है। Rules लिस्ट में ऊपर से चलते हैं। खास rules ("VIP order") को आम rules ("Any message") से ऊपर रखें।
- **Any message arrives** वाला rule, जिसमें **Don't run other rules after this one** चालू है, अपने नीचे के सारे rules रोक देगा। ऐसे rules सबसे नीचे रखें।
- एक rule में 10 condition और 10 action तक।
- अगर rule में **Opt the contact out** है, तो उसके जवाब छोड़ दिए जाते हैं, ताकि opt-out करते समय कोई मैसेज न जाए।
- Flow शुरू करने वाला rule कुछ नहीं करता अगर contact पहले से किसी flow में है।
- Agent rules देख सकते हैं, पर बदल सिर्फ़ owner और admin सकते हैं।

> [!WARNING]
> **Any message arrives** वाले rules बहुत जवाब भेजते हैं। इनमें हमेशा **Reply only once every** लगाएँ। बहुत ज़्यादा ऑटो-मैसेज से ग्राहक आपका नंबर block या report कर सकते हैं। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [अपने rules टेस्ट करें](/docs/test-rules)
- [Keyword replies सेट करें](/docs/keyword-replies)
- [Business hours सेट करें](/docs/business-hours)
