---
title: वेरिएबल और spintax से मैसेज पर्सनल बनाएँ
summary: मैसेज में हर ग्राहक का नाम और जानकारी डालें, और हर मैसेज को थोड़ा अलग बनाएँ।
keywords: वेरिएबल, नाम डालें, first name, placeholder, personalise, fallback, spintax, spin, random text, custom field, coupon code
---

## यह क्या करता है

**वेरिएबल** एक खाली जगह है जो अपने-आप भरती है, जैसे ग्राहक का नाम। **Spintax** कुछ शब्दों में से एक को रैंडम चुनता है, ताकि बल्क मैसेज सब एक जैसे न दिखें।
उदाहरण: Patel Sweets लिखता है `{Hi|Hello|Namaste} {{first_name|there}}!` और Asha को "Namaste Asha!" मिलता है, जबकि बिना नाम वाले कॉन्टैक्ट को "Hi there!"।

## शुरू करने से पहले

- अपने कॉन्टैक्ट नाम के साथ सेव करें। देखें [कॉन्टैक्ट जोड़ें](/docs/add-contact)।
- बिज़नेस वेरिएबल के लिए [Business details](/docs/business-details) भरें (नाम, वेबसाइट, पता, पेमेंट लिंक)।

## स्टेप्स

### वेरिएबल डालें

1. कोई भी मैसेज बॉक्स खोलें, जैसे **Templates** → **New template**।
2. बॉक्स के नीचे किसी चिप पर क्लिक करें, जैसे **First name**। यह `{{first_name|there}}` डाल देता है।
3. और विकल्पों के लिए टूलबार में **All variables** पर क्लिक करें।

   ![All variables पैनल, जिसमें सर्च बॉक्स और ग्रुप में बँटे वेरिएबल हैं](/docs-img/messaging/variables-panel.webp)

4. सर्च करें या स्क्रॉल करें, फिर डालने के लिए वेरिएबल पर क्लिक करें।
5. या बॉक्स में `{{` टाइप करें। एक लिस्ट खुलेगी। तीर वाली keys से चुनें और Enter दबाएँ।

### Fallback डालें

6. वेरिएबल के नाम के बाद `|` और वह शब्द लिखें जो वैल्यू खाली होने पर जाए: `{{first_name|there}}`।
7. अगर कॉन्टैक्ट का नाम नहीं है, तो ग्राहक को खाली जगह की जगह "there" दिखेगा।

### Spintax डालें

8. टूलबार में **Spin** पर क्लिक करें।
9. अपने ऑप्शन कॉमा लगाकर लिखें, जैसे "Hi, Hello, Namaste"।
10. **Insert** पर क्लिक करें। :app `{Hi|Hello|Namaste}` डाल देता है।
11. **Preview variants** के नीचे **Show** पर क्लिक करके मैसेज के कुछ अलग रूप देखें।

    ![Spin हेल्पर, जो एक ही मैसेज के अलग-अलग रूप दिखा रहा है](/docs-img/messaging/spin-helper.webp)

### असली कॉन्टैक्ट के लिए प्रिव्यू

12. टूलबार के दाएँ कोने में **Preview** पर क्लिक करें।
13. **Preview as contact** में कोई कॉन्टैक्ट चुनें, या fallback जाँचने के लिए **No contact (fallbacks)** चुनें।

### सभी वेरिएबल

हर वेरिएबल दो कर्ली ब्रैकेट में लिखें, जैसे `{{first_name}}`। उदाहरण वह है जो ग्राहक को दिखता है।

**Contact (कॉन्टैक्ट)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{first_name}}` | कॉन्टैक्ट के नाम का पहला शब्द | Priya |
| `{{last_name}}` | नाम का आखिरी शब्द (एक शब्द वाले नाम में खाली) | Sharma |
| `{{name}}` | कॉन्टैक्ट का पूरा नाम | Priya Sharma |
| `{{phone}}` | कंट्री कोड के साथ WhatsApp नंबर | +91 98XXX XX210 |
| `{{email}}` | कॉन्टैक्ट पर सेव ईमेल | priya@example.com |
| `{{company}}` | कॉन्टैक्ट पर सेव कंपनी | Sharma Traders |
| `{{city}}` | कॉन्टैक्ट की "city" कस्टम फ़ील्ड से | Pune |
| `{{stage}}` | लाइफ़साइकल स्टेज, जैसे Lead या Customer | Customer |
| `{{tags}}` | सारे टैग, कॉमा से अलग | VIP, Wholesale |
| `{{owner_name}}` | कॉन्टैक्ट का ज़िम्मेदार टीम मेंबर | Rahul |
| `{{custom.<key>}}` | आपकी कोई भी [कस्टम फ़ील्ड](/docs/custom-fields), जैसे `{{custom.birthday}}` | 12 Mar 2026 |

**Business (बिज़नेस)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{business_name}}` | Settings → Business details से | Patel Sweets |
| `{{business_whatsapp}}` | मैसेज भेजने वाला नंबर (या Business details वाला) | +91 98XXX XX111 |
| `{{business_website}}` | Settings → Business details से | https://example.com |
| `{{support_email}}` | Settings → Business details से | help@example.com |
| `{{business_address}}` | Settings → Business details से | SV Road, Andheri West |

**Date & time (तारीख और समय)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{today}}` | आपके workspace टाइम ज़ोन में आज की तारीख | 03 Dec 2026 |
| `{{tomorrow}}` | कल की तारीख | 04 Dec 2026 |
| `{{day_name}}` | आज का दिन | Thursday |
| `{{time}}` | अभी का समय | 4:30 PM |
| `{{greeting}}` | Good morning (सुबह 5 से दोपहर 12), Good afternoon (12 से 5) या Good evening | Good evening |

**Deals & billing (डील और बिलिंग)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{deal_title}}` | जिस डील पर काम हो रहा है, या कॉन्टैक्ट की सबसे नई खुली डील | Wedding order |
| `{{deal_value}}` | करेंसी के साथ डील की वैल्यू | ₹12,500 |
| `{{deal_due_date}}` | डील पूरी होने की अनुमानित तारीख | 10 Dec 2026 |
| `{{invoice_amount}}` | डील के आइटम का टोटल (या उसकी वैल्यू) | ₹12,500 |
| `{{payment_link}}` | Business details से आपका UPI या Razorpay लिंक | https://rzp.io/l/example |

**Campaign (कैंपेन)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{coupon_code}}` | हर कैंपेन में भरा जाता है (बाकी जगह खाली, इसलिए fallback लगाएँ) | DIWALI20 |
| `{{offer_end_date}}` | हर कैंपेन में भरा जाता है | 08 Dec 2026 |

**Links (लिंक)**

| वेरिएबल | मतलब | उदाहरण |
|---|---|---|
| `{{click_to_chat_link}}` | wa.me लिंक जो आपके नंबर से चैट खोलता है | https://wa.me/9198XXXXX111 |
| `{{form_link}}` | आपके सबसे नए चालू [चैट फ़ॉर्म](/docs/chat-forms) का लिंक | https://…/f/example |
| `{{opt_out_text}}` | मैसेज बंद करवाने का तरीका | Reply STOP to unsubscribe |

## जाँचें कि काम हुआ

- प्रिव्यू में `{{...}}` की जगह असली नाम दिखते हैं।
- अगर नारंगी रंग में "Unknown variable" दिखे, तो नाम की स्पेलिंग गलत है। वह खाली जाएगा। **All variables** से दोबारा चुनें।

## टिप्स और आम गलतियाँ

- नाम के साथ हमेशा fallback लगाएँ: `{{first_name|there}}`। चिप यह अपने-आप करती हैं।
- Spintax में एक कर्ली ब्रैकेट `{a|b|c}` होता है। वेरिएबल में दो `{{name}}`। इन्हें मिलाएँ नहीं।
- Spintax के अंदर वेरिएबल डाल सकते हैं: `{Hi|Hello} {{first_name|there}}`। ग्राहक का अपना नाम कभी spintax नहीं बनता।
- Spintax के अंदर spintax भी चलता है: `{Hi|Hello {friend|ji}}`। हेल्पर बताता है कि कितने अलग मैसेज बन सकते हैं।
- `{{coupon_code}}` और `{{offer_end_date}}` कैंपेन के **Message** स्टेप में भरे जाते हैं। बाकी जगह इनके साथ fallback लगाएँ।
- पुराने नाम `{{full_name}}` और `{{date}}` भी चलते हैं।
- कुछ मैसेज बॉक्स अपने खुद के वेरिएबल जोड़ते हैं (ग्रुप वेलकम, फ़ॉर्म, चैटबॉट फ़्लो)। ये **All variables** में "This message" के नीचे दिखते हैं।

> [!WARNING]
> Spintax मदद करता है, पर यह छूट नहीं है। जिन लोगों ने आपके मैसेज नहीं माँगे, उन्हें भेजने से नंबर फिर भी बैन होते हैं।
> हर मैसेज में 2–3 spin रखें (नमस्ते, आखिरी लाइन, इमोजी) और [सुरक्षित कैंपेन स्पीड](/docs/campaign-speed) अपनाएँ।

## आगे क्या

- [टेक्स्ट को bold, italic वगैरह बनाएँ](/docs/whatsapp-formatting)
- [टेम्पलेट बनाएँ](/docs/templates)
- [कैंपेन भेजें](/docs/campaigns)
