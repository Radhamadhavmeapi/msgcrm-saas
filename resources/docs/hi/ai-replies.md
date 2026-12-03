---
title: AI से ग्राहकों को जवाब दिलाएँ
summary: किसी नंबर पर AI ऑटो-रिप्लाई चालू करें। AI knowledge base से जवाब देता है और पक्का न हो तो टीम को सौंपता है।
keywords: ai reply, ai auto reply, एआई जवाब, chatbot ai, gpt, claude, अपने आप जवाब, confidence, handoff, persona, tone, भाषा, hinglish
---

## यह क्या करता है

**AI auto-reply** एक नंबर पर आने वाले WhatsApp मैसेज का जवाब AI से दिलाता है, सिर्फ़ आपके knowledge base से। जब वो पक्का न हो, चैट आपकी टीम के पास जाती है।
उदाहरण: रात 11 बजे कोई Patel Sweets से पूछता है "Is sugar-free barfi available?" AI price list से कुछ सेकंड में जवाब दे देता है।

## शुरू करने से पहले

- आपके अकाउंट पर AI उपलब्ध होना चाहिए। **AI assistant** खोलकर पीला नोट देखें:
  - "AI is not set up on this platform yet.": AI provider key सिर्फ़ platform admin जोड़ सकता है। अपने provider के support से बात करें।
  - "AI is not included in your plan.": AI features वाला plan चाहिए। देखें [Plans और billing](/docs/billing-plans)।
  - "This month's AI allowance is used up.": अगले महीने तक रुकें या plan बढ़ाएँ।
- आपके कारोबार की जानकारी वाला knowledge base। देखें [Knowledge base से AI को सिखाएँ](/docs/knowledge-base)।
- आपको workspace का owner या admin होना चाहिए।

## स्टेप्स

1. **Automation** खोलें और **Welcome & away** टैब पर क्लिक करें।
2. एक से ज़्यादा नंबर हों तो **Number** लिस्ट में नंबर चुनें।
3. **AI auto-reply** ढूँढें और उसका switch चालू करें।

   ![AI auto-reply कार्ड: assistant का नाम, tone, भाषा, confidence slider और निर्देश](/docs/img/automation/ai-auto-reply.webp)

4. सेटिंग भरें:
   - **Assistant name**: वो नाम जो AI इस्तेमाल करेगा, जैसे "Priya from Patel Sweets"।
   - **Tone**: कैसा लगे, जैसे "friendly and concise"।
   - **Language**: जैसे "Hinglish"। खाली छोड़ें तो ग्राहक की भाषा में जवाब।
   - **Hand over when confidence is below**: slider (30%–95%, पहले से 70%)। ज़्यादा मतलब कम पर ज़्यादा सुरक्षित AI जवाब।
   - **Extra instructions**: AI के लिए नियम, जैसे "Always mention free delivery above ₹999. Never discuss competitors."
   - **Message when handing over (optional)**: जब AI चैट टीम को सौंपे तब भेजा जाता है, जैसे "Let me get a team member to help you with that. 🙏"
5. **Save automatic replies** क्लिक करें।

## जाँचें कि काम हुआ

- **Keyword replies** टैब पर **Test it** इस्तेमाल करें। कोई rule न चले तो नतीजे में **AI auto-reply** ("The AI assistant writes a reply.") दिखता है। देखें [अपने rules टेस्ट करें](/docs/test-rules)।
- दूसरे फ़ोन से एक टेस्ट सवाल पूछें। AI का जवाब Live Chat में दिखेगा।
- बिना कुछ भेजे जवाब जाँचने के लिए **AI assistant** पेज पर **Try it** इस्तेमाल करें।

## टिप्स और आम गलतियाँ

- AI auto-reply उस नंबर पर welcome और away मैसेज की जगह ले लेता है। Keyword rules और chatbot flows फिर भी पहले चलते हैं।
- जब कोई टीम मेंबर Live Chat में जवाब देता है, तो AI उस चैट में 30 मिनट चुप रहता है।
- AI पक्का न हो तो चैट टीम के लिए खुल जाती है, और सौंपने वाला मैसेज एक व्यक्ति को 6 घंटे में ज़्यादा से ज़्यादा एक बार जाता है।
- AI उपलब्ध न रहे (plan, सेटअप या महीने की लिमिट), तो हर मैसेज टीम को सौंप दिया जाता है।
- **Holiday mode** में AI जवाब की जगह holiday मैसेज जाता है।
- AI को सिर्फ़ आपकी जानकारी से जवाब देने को कहा गया है, वो जान-बूझकर दाम या नियम नहीं बनाता। फिर भी, खासकर पहले हफ़्ते, Live Chat में उसके जवाब अक्सर जाँचें।
- Chatbot flows में बातचीत के किसी एक मोड़ पर AI जवाब के लिए **AI reply** स्टेप इस्तेमाल करें। देखें [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)।
- AI आपकी टीम की भी मदद करता है: Templates, Quick Send और Live Chat में AI बटन टेक्स्ट को बेहतर, छोटा, अनुवाद या Hinglish कर सकता है, और हर contact प्रोफ़ाइल पर चैट summary दिख सकती है।

> [!WARNING]
> AI आपके नंबर से असली मैसेज भेजता है। Knowledge base सही रखें और confidence slider 70% या उससे ऊपर रखें। गलत या ज़बरदस्ती बेचने वाले जवाबों से ग्राहक block और report करते हैं। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Knowledge base से AI को सिखाएँ](/docs/knowledge-base)
- [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)
- [चैट assign और transfer करें](/docs/assign-transfer)
