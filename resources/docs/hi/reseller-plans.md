---
title: अपने प्लान बनाएँ
summary: ग्राहकों के लिए अपने प्लान के नाम, दाम, limits और फ़ीचर तय करें।
keywords: reseller plans, रीसेलर प्लान, pricing, दाम, कीमत, limits, features, फ़ीचर, पैकेज, monthly, yearly, सालाना, hidden plan
---

## यह क्या करता है

**प्लान** वह पैकेज है जो आप बेचते हैं: एक दाम, साथ में limits (नंबर, मैसेज, कॉन्टैक्ट…) और फ़ीचर (API, चैटबॉट…)।
आपके ग्राहक अपने **Billing** पेज पर आपके प्लान देखते हैं और खरीद सकते हैं।

उदाहरण: Sharma Digital तीन प्लान बनाती है: "Starter" ₹499 महीना 1 नंबर के साथ, "Business" ₹999 में 2 नंबर, और "Pro" ₹1,999 में चैटबॉट और API के साथ।

## शुरू करने से पहले

- रीसेलर पैनल का access: [रीसेलर पैनल को जानें](/docs/reseller-overview)।
- अपनी limits जान लें। ये **Overview** पेज पर **Your limits** में हैं।

## स्टेप्स

1. रीसेलर पैनल के मेनू में **Plans** पर क्लिक करें।
2. **New plan** पर क्लिक करें।

   ![Plans पेज: प्लान कार्ड और New plan बटन हाइलाइट किया हुआ](/docs/img/reseller/plans.webp)

3. **Name** में प्लान का नाम लिखें, जैसे `Business`।
4. **₹ / month** में महीने का दाम लिखें, जैसे `999`।
5. चाहें तो **₹ / year** में सालाना दाम लिखें, जैसे `9999`।
6. Limits भरें। खाली बॉक्स का मतलब **Unlimited**:
   - **WhatsApp numbers**
   - **Messages per month**
   - **Contacts**
   - **Team members**
   - **Storage (MB)**
   - **Chatbot flows**
   - **Campaigns per month**
   - **API calls per month**

   ![New plan विंडो: नाम, दाम, limits, फ़ीचर और switch](/docs/img/reseller/plan-dialog.webp)

7. **Features** में टिक करें कि इस प्लान में क्या है: **api**, **webhooks** (integrations और webhooks), **chatbot**, **flow builder**, **ai** और **group tools**।
8. प्लान को ग्राहकों के Billing पेज पर दिखाने के लिए **Customers can buy it** ऑन रखें। सिर्फ़ हाथ से देने वाले प्राइवेट प्लान के लिए इसे बंद करें।
9. **Active** ऑन रखें।
10. **Save** पर क्लिक करें।

## जाँचें कि काम हुआ

- **Plan saved.** मैसेज दिखेगा।
- प्लान का कार्ड महीने का दाम, नंबर, महीने के मैसेज और `0 customers` दिखाएगा।
- **Hidden** badge मतलब **Customers can buy it** बंद है। **Off** badge मतलब प्लान active नहीं है।

## टिप्स और आम गलतियाँ

- अगर platform ने नंबर या मैसेज पर सीमा दी है, तो ये दो बॉक्स खाली नहीं रह सकते और आपकी सीमा से ऊपर नहीं जा सकते। विंडो के ऊपर आपकी सीमाएँ लिखी होती हैं।
- प्लान बदलने के लिए उसके कार्ड पर **Edit** पर क्लिक करें।
- जिस प्लान पर ग्राहक हैं, उसे डिलीट नहीं कर सकते (bin बटन ग्रे रहता है)। पहले उन्हें दूसरे प्लान पर ले जाएँ, या **Active** बंद करें।
- जब तक आप कोई प्लान नहीं बनाते, ग्राहकों को platform के प्लान दिखते हैं।
- किसी ग्राहक को हाथ से प्लान देने के लिए **Customers** पेज देखें: [ग्राहक जोड़ें और संभालें](/docs/reseller-customers)।

## आगे क्या

- [ग्राहकों से पेमेंट लें](/docs/reseller-payments)
- [ग्राहक जोड़ें और संभालें](/docs/reseller-customers)
