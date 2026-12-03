---
title: अपनी दुकान और टूल जोड़ें
summary: WooCommerce, Shopify, Zapier, Make, Pabbly या Google Sheets से अपने-आप WhatsApp मैसेज भेजें।
keywords: integration, इंटीग्रेशन, woocommerce, shopify, zapier, make, pabbly, google sheets, गूगल शीट, ऑर्डर कन्फ़र्मेशन, abandoned cart, अधूरा कार्ट, webhook url, दुकान
---

## यह क्या करता है

**Integration** किसी दूसरे टूल को :app से जोड़ता है। जब वहाँ कुछ होता है (नया ऑर्डर, शीट में नई लाइन), तो :app ग्राहक को कॉन्टैक्ट के रूप में सेव करता है और उसे WhatsApp मैसेज भेज सकता है।
आपको कोड नहीं लिखना। बस :app से एक **webhook URL** (एक प्राइवेट वेब पता) कॉपी करके दूसरे टूल में डालना है।

उदाहरण: Patel Sweets अपनी WooCommerce दुकान जोड़ता है। हर नए ऑर्डर पर WhatsApp पर "Hi Priya, order #1042 (₹1,250) is confirmed!" जाता है।

## शुरू करने से पहले

- आप workspace के **Owner** या **Admin** हों: [टीम और रोल](/docs/team-roles)।
- जुड़ा हुआ नंबर: [अपना नंबर जोड़ें](/docs/connect-qr)।
- आपके प्लान में integrations (**webhooks** फ़ीचर) हो। नहीं तो आने वाले events छोड़ दिए जाते हैं।
- चाहें तो एक तैयार मैसेज template: [Template बनाएँ](/docs/templates)।

## स्टेप्स

### :app में integration बनाएँ

1. बाएँ मेनू में **Workspace** के नीचे **Integrations** पर क्लिक करें।
2. अपने टूल के कार्ड पर क्लिक करें: **WooCommerce**, **Shopify**, **Zapier / Make / Pabbly** या **Google Sheets**।

   ![Integrations पेज पर चार टूल कार्ड, WooCommerce हाइलाइट किया हुआ](/docs-img/developers/integrations-page.webp)

3. विंडो के ऊपर लिखी छोटी जानकारी पढ़ें। उसमें लिखा है कि उस टूल में URL कहाँ डालना है।
4. **Name** वैसा ही रखें या बदलें।
5. WooCommerce, Shopify और Zapier के लिए आप **Signing secret** डाल सकते हैं (एक साझा password जो साबित करता है कि request असली है)। हर टूल की टिप्स नीचे देखें।
6. **Send from** बॉक्स में नंबर चुनें, या **First connected number** रहने दें।
7. चाहें तो tag बॉक्स में एक tag चुनें, ताकि इस टूल से आने वाले हर ग्राहक को वह tag मिले। ज़रूरत न हो तो **No tag** रहने दें।
8. नए ग्राहकों को **Contacts** में जोड़ने के लिए **Save customers as contacts** टिक रहने दें।
9. **WhatsApp messages** में जिस event पर मैसेज भेजना है उसका switch ऑन करें, जैसे **Order placed**।
10. हर event के लिए **Write a message** चुनकर टेक्स्ट लिखें, या अपना कोई template चुनें। आप `{{customer_name}}`, `{{order_id}}` और `{{order_total}}` जैसे store variables इस्तेमाल कर सकते हैं।

    ![Connect WooCommerce विंडो: secret, Send from, tag बॉक्स और WhatsApp messages के switch](/docs-img/developers/integration-woo-dialog.webp)

11. **Create and show the webhook URL** पर क्लिक करें।
12. Integration अब **Connected** में दिखेगा। उस पर **Settings** पर क्लिक करें।

    ![जुड़ा हुआ integration: events की गिनती, Settings बटन और हाल के events का log](/docs-img/developers/integration-connected.webp)

13. विंडो के ऊपर **Webhook URL** के पास वाले copy बटन पर क्लिक करें।

### अपने टूल में URL डालें

**WooCommerce**

1. WordPress में **WooCommerce → Settings → Advanced → Webhooks** पर जाएँ और एक webhook जोड़ें।
2. Topic **Order created**, Delivery URL = आपका webhook URL, Secret = वही signing secret जो :app में डाला, API version **WP REST API v3**। सेव करें।
3. इसी तरह topic **Order updated** के साथ दूसरा webhook जोड़ें।
   - "Order shipped / completed" तब जाता है जब ऑर्डर का status **Completed** हो।
   - "Order cancelled" तब जाता है जब status **Cancelled**, **Refunded** या **Failed** हो।

**Shopify**

1. Shopify admin में **Settings → Notifications → Webhooks** पर जाएँ।
2. **Order creation**, **Order fulfillment**, **Order cancellation** और **Checkout creation** के webhooks बनाएँ। Format **JSON**, URL = आपका webhook URL।
3. Shopify उसी पेज पर एक signing key दिखाता है। :app में वापस आकर **Settings** खोलें, उसे secret में डालें और **Save** पर क्लिक करें।
4. "Abandoned checkout" (अधूरा छोड़ा checkout) **Send after** में दिए मिनट तक रुकता है (कम से कम 15, default 60)। इस बीच ग्राहक ऑर्डर कर दे, तो reminder नहीं जाता।

**Zapier / Make / Pabbly**

1. अपने Zap या scenario में **Webhook / HTTP POST** step जोड़ें।
2. URL = आपका webhook URL। Body type JSON, जैसे:

```json
{
  "phone": "+919876543210",
  "name": "Asha Rao",
  "email": "asha@example.com",
  "tags": ["website-lead"],
  "template_id": 12,
  "vars": { "order_id": "A123" }
}
```

3. `phone` ज़रूरी है। `template_id` की जगह `text` भी भेज सकते हैं। `vars` की वैल्यू `{{order_id}}` जैसे variables भरती हैं।
4. अगर :app में **Every incoming request** ऑन किया है, तो हर request पर वही मैसेज जाता है।

**Google Sheets**

1. :app में Google Sheets integration की **Settings** खोलें और **Copy script** पर क्लिक करें।
2. अपनी Google Sheet में **Extensions → Apps Script** खोलें, script पेस्ट करें और सेव करें।
3. Apps Script में **Triggers → Add trigger** खोलें। function `sendNewRows` और event **On change** चुनें।
4. शीट की पहली लाइन में कॉलम के नाम `phone`, `name` और `email` रखें। हर नई लाइन एक कॉन्टैक्ट बनती है (और **New sheet row** ऑन हो तो मैसेज भी जाता है)।

> [!WARNING]
> Script पहली बार चलने पर शीट की **हर लाइन** भेज देता है। अगर **New sheet row** मैसेज ऑन है, तो उन सभी लोगों को मैसेज चला जाएगा। पहली बार के लिए मैसेज बंद रखें, या खाली शीट से शुरू करें। सिर्फ़ उन्हीं को मैसेज करें जिन्होंने हाँ कहा हो: [बैन से कैसे बचें](/docs/ban-safety)।

## जाँचें कि काम हुआ

- अपने फ़ोन नंबर से एक टेस्ट ऑर्डर करें (या टेस्ट लाइन जोड़ें)।
- :app में integration पर `1 events` और **last** के साथ समय दिखेगा।
- उसके नीचे log में event **processed** और "Message queued for +91…" जैसा दिखेगा।
- आपके फ़ोन पर WhatsApp मैसेज आएगा, और ग्राहक **Contacts** में दिखेगा।

## टिप्स और आम गलतियाँ

- **ignored** और "No valid phone number": ऑर्डर में फ़ोन नहीं है। Checkout में फ़ोन फ़ील्ड ज़रूरी करें।
- **failed** और "Signature check failed": :app और आपकी दुकान का secret मेल नहीं खाता। दोनों जगह दोबारा लिखें।
- Zapier, Make और Pabbly में secret खाली छोड़ें। ज़्यादातर ये टूल request पर signature नहीं लगा पाते, और लंबा URL खुद ही प्राइवेट है।
- कोई on/off switch नहीं है। Integration रोकने के लिए उसे bin बटन से डिलीट करें। उसका URL तुरंत काम करना बंद कर देता है, और दोबारा बनाने पर नया URL मिलता है।
- Opt-out कर चुके ग्राहकों को कभी मैसेज नहीं जाता।
- आने वाली chats भी Google Sheet में लिखनी हों, तो script को web app के रूप में deploy करें (**Deploy → New deployment → Web app**) और उसका URL [webhook](/docs/webhooks) में जोड़ें।

## आगे क्या

- [Webhooks से events पाएँ](/docs/webhooks)
- [मैसेज template बनाएँ](/docs/templates)
- [API से WhatsApp मैसेज भेजें](/docs/send-api)
