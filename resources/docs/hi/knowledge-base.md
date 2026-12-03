---
title: Knowledge base से AI को सिखाएँ
summary: अपनी price list, FAQ और नियम जोड़ें, ताकि AI ग्राहकों को सही जवाब दे।
keywords: knowledge base, नॉलेज बेस, ai, AI को सिखाएँ, faq, documents, pdf, web page, upload, ai assistant, try it, chatgpt, claude
---

## यह क्या करता है

**Knowledge base** वो सब है जो AI आपके कारोबार के बारे में जानता है। आप फ़ाइलें, वेब पेज या लिखा हुआ टेक्स्ट जोड़ते हैं, और AI ग्राहकों को सिर्फ़ इन्हीं से जवाब देता है।
उदाहरण: Patel Sweets अपनी price list की PDF और delivery इलाकों का नोट जोड़ता है। अब AI "Do you deliver to Navrangpura?" का जवाब दे सकता है।

## शुरू करने से पहले

- आपके अकाउंट पर AI उपलब्ध होना चाहिए। **AI assistant** खोलें: ऊपर पीला नोट दिखे तो पढ़ें।
  - "AI is not set up on this platform yet." Platform admin को AI provider key जोड़नी होगी (Admin → Settings → AI में)। अपने provider के support से बात करें।
  - "AI is not included in your plan." **See plans** क्लिक करके AI features वाला plan चुनें। देखें [Plans और billing](/docs/billing-plans)।
  - "This month's AI allowance is used up." अगले महीने तक रुकें या plan बढ़ाएँ।
- Sources जोड़ने के लिए आपको workspace का owner या admin होना चाहिए।

## स्टेप्स

1. बाएँ मेन्यू में **AI & automation** के नीचे **AI assistant** क्लिक करें।

   ![AI assistant पेज: बाईं ओर knowledge base और दाईं ओर Try it बॉक्स](/docs-img/automation/ai-page.webp)

2. **Knowledge base** के नीचे चुनें कि जानकारी कैसे जोड़नी है:
   - **File**: PDF, Word (.docx), .txt, .md या .csv फ़ाइल चुनें, 20 MB तक।
   - **Web page**: एक public पता पेस्ट करें, जैसे `https://yourshop.com/faq`।
   - **Text**: **Title** लिखें, जैसे "Delivery & returns", और अपना टेक्स्ट पेस्ट करें।
3. **Add** क्लिक करें।
4. थोड़ा रुकें। :app पढ़ते समय source पर **Processing** दिखता है, फिर **Ready** और passages (टेक्स्ट के छोटे हिस्से जिनमें AI खोजता है) की गिनती।

   ![लिस्ट में Ready बैज वाला एक knowledge source](/docs-img/automation/knowledge-list.webp)

5. दाईं ओर **Try it** में टेस्ट करें। ग्राहक जैसा सवाल लिखें, जैसे "What is the price of kaju katli?", और **Ask the AI** क्लिक करें।
6. जवाब और **Confidence** (AI कितना पक्का है) पढ़ें। **Based on … passages** खोलकर देखें कि उसने कौन सा टेक्स्ट इस्तेमाल किया।

## जाँचें कि काम हुआ

- हर source पर **Ready** दिखता है।
- **Try it** सही जवाब देता है। अगर "No answer — this would be handed to your team." आए, तो उस सवाल की जानकारी अभी knowledge में नहीं है। उसे जोड़ें।

## टिप्स और आम गलतियाँ

- तथ्य सीधे-सीधे लिखें: दाम, समय, पता, delivery इलाके, वापसी के नियम, पेमेंट के तरीके। सवाल-जवाब वाली लिस्ट बहुत अच्छी चलती है।
- Source पर **Failed** और कारण दिखे, जैसे स्कैन की हुई PDF जिसमें पढ़ने लायक टेक्स्ट नहीं, या पेज जो खुला नहीं। ठीक करके retry आइकन क्लिक करें, या टेक्स्ट हाथ से जोड़ें।
- सिर्फ़ public वेब पेज चलते हैं। Login वाले पेज नहीं पढ़े जाते, और 5 MB से बड़े पेज मना हो जाते हैं।
- पुराने दाम से गलत जवाब मिलते हैं। कुछ बदले तो पुराना source (bin आइकन) हटाएँ और नया जोड़ें।
- एक workspace में 200 sources तक।
- ऊपर की पट्टी **AI tokens this month** दिखाती है (token टेक्स्ट का छोटा हिस्सा है जो AI पढ़ता या लिखता है)। हर जवाब में कुछ खर्च होते हैं।
- दाईं ओर **Where AI works** बताता है AI कहाँ इस्तेमाल होता है: ऑटो-रिप्लाई, Templates, Quick Send और Live Chat में AI बटन, चैट summary, और flows में AI reply स्टेप।

## आगे क्या

- [AI से ग्राहकों को जवाब दिलाएँ](/docs/ai-replies)
- [Flow के हर स्टेप की जानकारी](/docs/flow-nodes)
- [WhatsApp बैन से बचें](/docs/ban-safety)
