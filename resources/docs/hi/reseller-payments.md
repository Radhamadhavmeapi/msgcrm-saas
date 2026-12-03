---
title: ग्राहकों से पेमेंट लें
summary: ग्राहकों के प्लान का पेमेंट UPI, बैंक ट्रांसफ़र या Razorpay से लें, approve करें और GST invoice भेजें।
keywords: reseller payments, पेमेंट, भुगतान, upi, bank transfer, बैंक ट्रांसफ़र, razorpay, approve, reject, invoice, बिल, gst, gstin, manual payment, कैश, चेक, utr
---

## यह क्या करता है

आप ग्राहकों का पेमेंट खुद, सीधे अपने UPI, बैंक खाते या Razorpay में ले सकते हैं।
पेमेंट approve होते ही ग्राहक का प्लान तुरंत शुरू या renew हो जाता है, और आपकी जानकारी वाला invoice बन जाता है।

उदाहरण: Iyer Clinic, Sharma Digital के UPI ID पर ₹999 भेजता है और UTR नंबर डालता है। Sharma Digital बैंक ऐप में देखकर **Approve** पर क्लिक करती है, और क्लिनिक का प्लान एक महीना और चलता है।

## शुरू करने से पहले

- आपके अपने प्लान: [अपने प्लान बनाएँ](/docs/reseller-plans)।
- आपका UPI ID, बैंक की जानकारी, या Razorpay keys (Razorpay dashboard से)।
- GST invoice के लिए: आपका GSTIN और registered पता।

## स्टेप्स

### पेमेंट के तरीके सेट करें

1. रीसेलर पैनल के मेनू में **Payments** पर क्लिक करें।
2. **Payment methods** पर क्लिक करें।

   ![Payments पेज: To review टैब और Payment methods बटन हाइलाइट किया हुआ](/docs/img/reseller/payments.webp)

3. **UPI**: switch ऑन करें। अपना **UPI ID** (जैसे `sharmadigital@okhdfcbank`) और **Payee name** लिखें।
4. **Bank transfer**: switch ऑन करें। **Account name**, **Account number**, **IFSC** और **Bank name** भरें।
5. **Razorpay** (ज़रूरी नहीं): switch ऑन करें। अपना **Key ID**, **Key secret** और **Webhook secret** पेस्ट करें।
6. Razorpay इस्तेमाल करते हैं, तो उन बॉक्स के नीचे दिखा **Razorpay webhook URL** कॉपी करें। Razorpay dashboard में इस URL और `payment.captured`, `payment.failed` events के साथ, उसी webhook secret से एक webhook जोड़ें।
7. **Invoice details** में **Company name on invoices**, **GSTIN**, **State code** (2 अंक, जैसे महाराष्ट्र के लिए `27`), **Invoice prefix** (जैसे `SD-`) और अपना **Registered address** भरें।

   ![Your payment methods विंडो: UPI, Bank transfer, Razorpay और Invoice details](/docs/img/reseller/payment-methods-dialog.webp)

8. **Save** पर क्लिक करें।

### पेमेंट approve या reject करें

1. आपके ग्राहक अपने **Billing** पेज से आपके तरीकों से पेमेंट करते हैं। UPI और बैंक पेमेंट **To review** टैब में रुकते हैं।
2. लाइन देखें: ग्राहक, प्लान, रकम, तरीका और **Ref** (ग्राहक का डाला UTR या transaction नंबर)।
3. **Proof** बटन हो तो उस पर क्लिक करके उनका screenshot देखें।
4. अपने बैंक या UPI ऐप में जाँचें कि पैसा सच में आया है।
5. **Approve** पर क्लिक करके कन्फ़र्म करें। प्लान तुरंत लागू हो जाता है।

   ![जाँच के लिए रुका पेमेंट: Proof, Approve और Reject बटन](/docs/img/reseller/payment-review.webp)

6. पैसा नहीं आया तो **Reject** पर क्लिक करें, कारण लिखें (जैसे `UTR not found in our bank statement`) और **Reject** पर क्लिक करें। ग्राहक को कारण दिखेगा और वह फिर से भेज सकता है।

### कैश या चेक पेमेंट दर्ज करें

1. **Manual payment** पर क्लिक करें।
2. **Customer** चुनें।
3. **Plan** और प्लान चुनें, या **Wallet top-up** और ₹ में रकम।
4. **Reference (receipt / cheque no.)** लिखें।
5. **Record and apply** पर क्लिक करें। यह तुरंत लागू होता है और invoice बनता है।

## जाँचें कि काम हुआ

- पेज के ऊपर लिखा होगा **You collect your customers' payments. Review UPI and bank transfers here.**
- Approve हुए पेमेंट **Approved** टैब में जाते हैं और उन पर **Invoice** बटन दिखता है।
- **Customers** पेज पर ग्राहक के प्लान में नई **until** तारीख दिखती है।
- **Overview** पेज के **Revenue** बॉक्स में यह पेमेंट जुड़ जाता है।

## टिप्स और आम गलतियाँ

- कोई तरीका ऑन न हो, तो ग्राहकों का पेमेंट platform लेता है।
- Razorpay पेमेंट webhook से अपने-आप कन्फ़र्म होते हैं। उन्हें approve नहीं करना पड़ता।
- उसी प्लान का renewal approve करने पर मौजूदा expiry के बाद एक महीना (या साल) जुड़ता है, ताकि ग्राहक के दिन न कटें।
- Secrets encrypted रखे जाते हैं। सेव किया secret बनाए रखने के लिए सेव करते समय उसका बॉक्स खाली छोड़ें।
- **Approve** से पहले हमेशा बैंक में पैसा जाँचें। इस पेज से approval वापस नहीं हो सकता।

## आगे क्या

- [ग्राहक जोड़ें और संभालें](/docs/reseller-customers)
- [अपने प्लान बनाएँ](/docs/reseller-plans)
