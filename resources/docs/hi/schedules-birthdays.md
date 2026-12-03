---
title: Scheduled मैसेज और birthday wishes
summary: मैसेज बाद में या बार-बार भेजें, और हर साल contacts को जन्मदिन पर शुभकामना दें।
keywords: schedule, शेड्यूल, बाद में भेजें, recurring, हर दिन, हर हफ़्ते, हर महीने, birthday, जन्मदिन, anniversary, सालगिरह, date greeting, reminder
---

## यह क्या करता है

**Schedule** तय समय पर मैसेज भेजता है, एक बार या बार-बार (हर दिन, हफ़्ते या महीने)। **Date greeting** हर साल हर contact के लिए सेव की गई तारीख पर, जैसे जन्मदिन पर, शुभकामना भेजता है।
उदाहरण: Patel Sweets हर सोमवार 10:00 बजे अपने "Regulars" segment को "This week's offers" भेजता है, और हर ग्राहक को उसके जन्मदिन पर बधाई।

## शुरू करने से पहले

- एक जुड़ा हुआ WhatsApp नंबर। देखें [QR code से नंबर जोड़ें](/docs/connect-qr)।
- आपको workspace का owner या admin होना चाहिए।
- लोगों के समूह को भेजने के लिए: एक segment। देखें [Segments](/docs/segments)।
- जन्मदिन के लिए: एक **Date** custom field (जैसे "Birthday"), जो contacts के लिए भरा हो। देखें [Custom fields](/docs/custom-fields)।

## स्टेप्स

### Scheduled मैसेज बनाएँ

1. **Automation** खोलें और **Schedules** टैब पर क्लिक करें।
2. **New schedule** क्लिक करें।

   ![New scheduled message फ़ॉर्म: नाम, किसे भेजना, मैसेज और दोहराने की सेटिंग](/docs-img/automation/schedule-dialog.webp)

3. **Name** लिखें, जैसे "Monday offers"।
4. **From number** में **First connected number** रहने दें या कोई नंबर चुनें।
5. **To** में **A segment**, **Specific numbers** या **All contacts** चुनें।
   - **A segment** के लिए **Segment** में उसे चुनें।
   - **Specific numbers** के लिए **Numbers** में फ़ोन नंबर पेस्ट करें।
6. **Message** में **Write a message** रखकर मैसेज लिखें, या कोई **Template: …** चुनें।
7. **Repeat** में **Once**, **Every day**, **Every week** या **Every month** चुनें।
   - **Every week**: **On** में दिन चुनें।
   - **Every month**: **Day of month** (1–31) लिखें।
8. **At** में समय डालें।
9. **Date** (एक बार के लिए) या **Starting** तारीख डालें। दोहराने वाले में **Ending (optional)** तारीख भी डाल सकते हैं।
10. **Time zone** जाँचें, फिर **Save schedule** क्लिक करें।

### Schedule रोकें या हटाएँ

11. लिस्ट में pause या play बटन से उसे रोकें या फिर चालू करें, या bin से हटाएँ।

### जन्मदिन या सालगिरह की शुभकामना सेट करें

12. उसी टैब पर नीचे **Birthdays & anniversaries** तक जाएँ।

   ![Birthdays & anniversaries हिस्सा, New date greeting फ़ॉर्म के साथ](/docs-img/automation/birthday-greeting.webp)

13. **New date greeting** में **Name** लिखें, जैसे "Birthday wishes"।
14. **Date field** में अपना तारीख वाला field चुनें, जैसे "Birthday"।
15. **Send at** में दिन का समय चुनें।
16. मैसेज लिखें या template चुनें। उदाहरण: "Happy birthday {{first_name|}}! 🎂 Enjoy 10% off any sweet box today."
17. **Save greeting** क्लिक करें।

## जाँचें कि काम हुआ

- Schedule लिस्ट में **Active**, दोहराने का तरीका, समय और **Next: …** के साथ दिखता है।
- हर बार चलने पर runs की गिनती बढ़ती है। हर run **Campaigns** पेज पर भी schedule के नाम, तारीख और समय के साथ दिखता है, ताकि आप delivery देख सकें। देखें [Campaign रिपोर्ट](/docs/campaign-reports)।
- Greeting में "Field … at …" और अब तक भेजी गई शुभकामनाओं की गिनती दिखती है। उसके switch से उसे बंद करें।

## टिप्स और आम गलतियाँ

- Opt-out कर चुके contacts हमेशा छोड़ दिए जाते हैं। देखें [Opt-out, opt-in और सहमति](/docs/opt-out)।
- हर run एक छोटे campaign की तरह जाता है: मैसेजों के बीच करीब 8–20 सेकंड, और हर 50 के बाद 3 मिनट का ठहराव।
- "This schedule has no future run" का मतलब तारीख और समय बीत चुके हैं। आगे का समय चुनें।
- छोटे महीने में 31 तारीख चुनी हो तो मैसेज उस महीने के आखिरी दिन जाता है।
- जन्मदिन में सिर्फ़ दिन और महीना देखा जाता है; साल नहीं। जिनका तारीख field खाली है, वो छूट जाते हैं।
- Date greetings आपके पहले जुड़े हुए नंबर से जाती हैं।
- अभी कोई तारीख field नहीं है तो पेज पर **Add a date field first** और **Custom fields** बटन दिखता है।

> [!WARNING]
> बड़ी लिस्ट को बार-बार मैसेज आम campaign जैसा ही है। सिर्फ़ सहमति देने वालों को भेजें, हर मैसेज की असली वजह हो, और रोज़ प्रमोशन न भेजें। बहुत अनचाहे मैसेज से block और बैन होता है। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Segments](/docs/segments)
- [Custom fields](/docs/custom-fields)
- [Campaign की स्पीड और सुरक्षित भेजना](/docs/campaign-speed)
