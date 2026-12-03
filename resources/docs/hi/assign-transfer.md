---
title: चैट assign और transfer करें
summary: हर चैट का एक मालिक तय करें, नोट के साथ साथी को सौंपें, या नई चैट अपने-आप बाँटें।
keywords: assign, असाइन, transfer, ट्रांसफ़र, चैट सौंपना, मालिक, agent, round robin, available, away, working hours, bulk, select
---

## यह क्या करता है

Assign करने से हर चैट का एक मालिक बनता है, ताकि दो लोग एक ही ग्राहक को जवाब न दें।
Transfer से आप चैट एक छोटे नोट के साथ साथी को दे सकते हैं। Round robin नई चैट अपने-आप बाँट सकता है।

उदाहरण: Sharma Traders में Ravi को बल्क ऑर्डर की चैट मिली। वह नोट "50 डिब्बे चाहिए, price list भेजो" के साथ उसे Diya को transfer करता है।

## शुरू करने से पहले

- आपके workspace में साथी जुड़े हों: [टीम और रोल](/docs/team-roles)।
- Round robin चालू करने के लिए Owner या Admin रोल चाहिए।

## स्टेप्स

### चैट assign करें

1. **Live Chat** में चैट खोलें।
2. चैट के ऊपर **Assign** बटन (इंसान वाला आइकन) पर क्लिक करें।

   ![Assign मेन्यू खुला: Assign to me, टीम के लोग और Unassign](/docs/img/live-chat/assign-menu.webp)

3. **Assign to me** पर या किसी साथी के नाम पर क्लिक करें।
4. मालिक हटाने के लिए **Unassign** पर क्लिक करें।

### नोट के साथ transfer करें

1. चैट खोलें।
2. ऊपर **Transfer** (दो तीर वाला आइकन) पर क्लिक करें।
3. लिस्ट से साथी चुनें।
4. **Note for them (optional)** में उनके लिए नोट लिखें।
5. **Transfer** पर क्लिक करें।

   ![Transfer chat विंडो: साथी चुना हुआ और नोट लिखा हुआ](/docs/img/live-chat/transfer-dialog.webp)

### एक साथ कई चैट assign करें

1. चैट लिस्ट में **Select** पर क्लिक करें।
2. जो चैट चाहिए उन पर टिक करें।
3. ऊपर आए बार में **Assign** पर क्लिक करें, फिर नाम (या **Unassign**) चुनें।

   ![दो चैट पर टिक और Assign, Resolve, Label और स्टार बटन वाला बार](/docs/img/live-chat/bulk-select.webp)

4. Select मोड से निकलने के लिए **Done** पर क्लिक करें।

### नई चैट अपने-आप बाँटें (round robin)

1. Live Chat में **Team performance** (घंटी के पास चार्ट आइकन) पर क्लिक करें।
2. **Service levels, CSAT and assignment** में **Round robin: assign new chats to available agents in working hours** चालू करें।
3. **Save** पर क्लिक करें।
4. हर साथी चैट लिस्ट के ऊपर **Available** स्विच सेट करे। नई चैट नहीं चाहिए तो इसे बंद करें (**Away** दिखेगा)।
5. चाहें तो agents टेबल में **Hours** (**Always** या **Set**) पर क्लिक करके हर व्यक्ति के काम के दिन और समय चुनें।

## जाँचें कि काम हुआ

- चैट लिस्ट में हर assign की गई चैट पर मालिक का नाम (या **You**) दिखता है।
- **Mine** टैब में आपकी चैट दिखती हैं।
- Transfer के बाद चैट में पीला नोट "Transferred: …" दिखता है और साथी को notification मिलती है (अगर उसने push notifications चालू किए हैं)।

## टिप्स और आम गलतियाँ

- बिना मालिक वाली चैट में जवाब देने पर वह अपने-आप आपको assign हो जाती है।
- Round robin सिर्फ़ उन्हीं को चैट देता है जो **Available** हैं और अपने काम के समय में हैं। कोई न हो तो चैट unassigned रहती है।
- Round robin सिर्फ़ नई, बिना मालिक वाली चैट देता है। किसी से चैट वापस नहीं लेता।
- फ़ोन पर **Assign** और **Transfer** बटन नहीं दिखते। **Select** → **Assign** इस्तेमाल करें।
- Transfer नोट internal note की तरह सेव होता है। ग्राहक उसे कभी नहीं देखता।

## आगे क्या

- [Internal notes लिखें और साथी को @mention करें](/docs/notes-mentions)
- [चैट का status, snooze और labels](/docs/chat-status-snooze)
- [टीम और रोल](/docs/team-roles)
