<?php

/*
 * MaddoxPay's vocabulary, as it must appear in the host's
 * config/smart-ai-assistant.php. The feature tests run with it so the
 * characterization tests keep pinning MaddoxPay's behaviour, while the
 * package defaults stay generic (see GenericDefaultsTest).
 */
return [
    'default_service' => 'AEPS',

    'understanding' => [
        'patterns' => [
            'greeting' => [
                '/^(hi|hello|hey|hii+|helo|hlo|namaste|namaskar)[\s\!\.\?]*$/iu',
                '/^(good\s*(morning|afternoon|evening|night|day))[\s\!\.\?]*$/iu',
                '/^(howdy|sup|yo|hiya)[\s\!\.\?]*$/iu',
                // Polite openers and sign-offs with no question in them
                '/^(sir(\s+ji)?|ji+|dear\s+(sir|madam|team|support(\s+team)?)|ok+|okay|good|thanks?|thank\s*you)[\s\!\.\?]*$/iu',
            ],
            // Package defaults, plus test messages and keyboard mashing
            'noise' => [
                '/^(test|testing|123|abc|xyz|qwerty|asdf)[\s]*$/iu',
                '/^([a-z])\1{2,}$/iu',
                '/^[\W\d\s]+$/iu',
                '/^.{1,2}$/iu',
                '/^(this\s+is\s+)?(a\s+)?test(ing)?\b/iu',
                // One "word" without vowels, except real abbreviations
                '/^(?!(nsdl|dmt|dth|kyc|ckyc|txn|imps|neft|rtgs|upi|bbps|ppf|gst)$)[b-df-hj-np-tv-z]{4,}$/iu',
            ],
            'vague' => [
                '/^(help|help me|need help|i need help)[\s\!\.\?]*$/iu',
                '/^(issue|problem|error|not working)[\s\!\.\?]*$/iu',
                '/^(something (is )?(wrong|broken|not working))[\s\!\.\?]*$/iu',
                '/^(it\'?s? not working)[\s\!\.\?]*$/iu',
                '/^(please help)[\s\!\.\?]*$/iu',
                '/^(kuch gadbad hai|kaam nahi kar (pa )?raha( h(u|oo|ai))?)[\s\!\.\?]*$/iu',
                // Says that something fails, not what ("error aa raha hai", "refund nahi aaya")
                '/^(sir\s+|plz\s+|please\s+)?(koi\s+|kuch\s+|ek\s+|some\s+|an?\s+)?(error|eror|problem|issue|dikkat|samasya)\s+(is\s+)?(aa?\s*rah?[aie]|aat[aie]|ho\s*rah?[aie]|coming|showing)(\s+(hai|he|h))?[\s\!\.\?]*$/iu',
                '/^(कोई\s+|कुछ\s+)?(एरर|समस्या|दिक्कत|प्रॉब्लम)\s+(आ|हो)\s+(रहा|रही)(\s+है)?[\s\!\.\?।]*$/iu',
                '/^(mera\s+|my\s+)?refund\s+(nahi|nhi|nai|not)\s+(aaya|aya|mila|received|come)(\s+(hai|he|h))?[\s\!\.\?]*$/iu',
                // Only a service name, optionally with "issue"/"not working" ("payout issue", "pan card")
                '/^(sir\s+|plz\s+|please\s+)?(my\s+)?(pan(\s*card)?|nsdl|uti|aeps|pay\s*out|payment|settle?ment|settelment|withdraw(al)?|kyc|e-?kyc|m\s*-?atm|micro\s*atm|dmt|wallet|irctc|transaction|txn|service|id)?\s*(issue|issu|isu|problem|prob|error|fail(ed)?|not\s+work(ing)?(\s+this)?|no\s+work|ke\s+bare\s+me(in)?)?[\s\!\.\?]*$/iu',
            ],
            // Requests only a person can carry out: activating, cancelling, installing,
            // changing account details. They get the escalation reply and "Raise ticket".
            'escalation_request' => [
                // Package defaults (a type listed here replaces them)
                '/\b(talk to (a\s*)?(human|agent|person|support|executive))\b/iu',
                '/\b(call me|call back|contact me)\b/iu',
                '/\b(escalate|escalation|raise (a\s*)?complaint)\b/iu',
                '/\b(speak to (a\s*)?(manager|supervisor))\b/iu',
                '/\b(need (a\s*)?(human|real person))\b/iu',
                '/\b(this (is\s*)?(not helping|useless))\b/iu',
                // "activate / enable / act ... service / id"; not "how to activate" (a question)
                // and not "not active" / "active nahi" (a status the user reports)
                '/^(?!.*\b(how|kaise|kese|kaisa|kse)\b)(?!.*\b(not|nahi|nhi|in)\s*activ)(?!.*\bactiv\w*\s+(nahi|nhi|nai)\b).*\b(activ\w*|actv\w*|act|enable|chalu|start)\b.{0,40}\b(service|services|id|pan|aadh?aa?r\s*pay|adhar\s*pay|aeps|dmt|irctc|m\s*-?atm|ayushman|pmjay|card)\b/iu',
                // "pan service active", "pan card service enable", "payout chalu karo"
                '/^(?!.*\b(how|kaise|kese|not|nahi|nhi)\b).*\b(service|services|id|pan|aadh?aa?r\s*pay|adhar\s*pay|aeps|dmt|irctc|payout)\s+(activ\w*|enable\w*|chalu|chalo)\b(?!\s+(nahi|nhi|nai))/iu',
                '/^(please\s+|plz\s+|ye\s+\w+\s+)?(chalu|chalo)\s+kar\w*/iu',
                // Close, disable or block an ID / account
                '/\b(delete|disable|deactivat\w*|off\s+kar\w*|band\s+kar\w*)\b.{0,30}\b(id|account|merchant|marchant|txn|transaction)\b|\b(id|account|merchant|marchant)\b.{0,30}\b(delete|disable|deactivat\w*|off\s+kar\w*|band\s+kar\w*)\b|\bid\s+block/iu',
                // Asking for an agent / service ID
                '/\b(agent|aajent|ajent)\s*id\b|\bid\s+(chahiye|chaiye|nahi\s+di|nhi\s+di|nahi\s+mili|nhi\s+mili)/iu',
                // Cancel a transaction, token or application (a request, not "was cancelled")
                '/\b(cancel|cancle|cansel|cencil|cancal|rijekt)\b(?!\s+(ho|hua|kiya|kar\s+diya))(?!.*\brefund\w*\s+(not|nahi|nhi|abhi))/iu',
                // Install a device driver / RD service
                '/\b(install\w*|instalation)\b/iu',
                // Forgotten password, change of registered details
                '/\b(password|passwors)\b.{0,40}\b(bhul\w*|forgot\w*|forget|reset)\b|\b(bhul\w*|forgot\w*)\b.{0,40}\b(password|passwors)\b/iu',
                '/\b(change|edit|update)\w*\b.{0,30}\b(mobile|mob|number|no|account|email|name)\b/iu',
            ],
            'abuse_mild' => [
                '/\b(damn|crap|sucks|stupid|useless|rubbish|pathetic|worst)\b/iu',
                '/\b(bakwas|bekaar|wahiyat|ghatiya)\b/iu',
            ],
            'abuse_severe' => [
                '/\b(f+u+c+k+|shit|bastard|bitch|ass+hole)\b/iu',
                '/\b(kill|murder|die|threat)\b/iu',
                '/\b(madarch[o0]d|bhench[o0]d|chutiya|gandu|harami|saala|kutta|kamina)\b/iu',
                '/\b(randi|hijra|chakka)\b/iu',
            ],
        ],
        // The first category with a matching keyword wins, so specific services come first
        'categories' => [
            'AADHAAR_PAY' => ['aadhaar pay', 'aadhar pay', 'adhar pay'],
            'MATM'        => ['matm', 'm atm', 'm-atm', 'micro atm', 'microatm', 'mini atm'],
            'DEVICE'      => ['rd service', 'driver', 'mantra', 'morpho', 'startek', 'biometric device', 'fingerprint device', 'l1 device'],
            'KYC'         => ['kyc', 'ekyc', 'e-kyc', 'onboarding', 'onboard', 'on boarding', 'onbording', 'unboding', 'registration', 'ragistration', 'rejistration', 'mismatch', 'missmatch', 'mishmatch', 'missmatched', 'name not matching'],
            'PAN'         => ['pan', 'pen card', 'nsdl', 'uti', 'pan card', 'token', 'tokan', 'acknowledgement', 'ack'],
            'IRCTC'       => ['irctc', 'train', 'railway', 'pnr', 'tatkal'],
            'RECHARGE'    => ['recharge', 'topup', 'jio', 'airtel', 'vi', 'vodafone', 'bsnl', 'dth', 'd2h', 'operator'],
            'DMT'         => ['dmt', 'money transfer', 'remitter', 'remittance', 'sender'],
            'BBPS'        => ['bbps', 'bill payment', 'electricity bill', 'bijli'],
            'FASTAG'      => ['fastag'],
            'PMJAY'       => ['ayushman', 'pmjay'],
            'AEPS'        => ['aeps', 'apes', 'withdrawal', 'withdraw', 'withdrawl', 'withdral', 'widrawal', 'withrowal', 'cash deposit', 'deposit', 'deposite', 'balance enquiry', 'mini statement', 'fingerprint', 'biometric', '2fa', 'two step'],
            'PAYOUT'      => ['payout', 'pay out', 'settlement', 'settelment', 'settle', 'settel', 'fund transfer', 'cash out', 'imps', 'neft', 'rtgs', 'beneficiary'],
            'WALLET'      => ['add fund', 'add money', 'load wallet', 'zaakpay', 'wallet'],
        ],
    ],

    // Replies follow the user's language: English, Hindi (Devanagari) or
    // Hinglish (Hindi in Latin letters). The knowledge base has no Hinglish
    // column, so Hinglish questions get the Hindi KB answer.
    'locales' => [
        'default'   => 'en',
        'available' => [
            'en'      => ['label' => 'English'],
            'hi'      => ['label' => 'हिंदी', 'script' => 'Devanagari'],
            'hi-Latn' => [
                'label'    => 'Hinglish',
                'patterns' => [
                    '/\b(kaise|kaisa|kaisi|kya|kyu|kyun|kyon|nahi|nahin|nhi|hai|hain|karen|karein|karna|karu|kare|karo|mera|meri|mere|mujhe|hamara|aapka|paisa|paise|wapas|aaya|aayi|gaya|gayi|raha|rahi|hua|hui|kab|kahan|kitna|abhi|bhi|aur|lekin|se|ko|ka|ki|ke|par|kiya|diya|gya|gyi|rha|rhi|rhe|kar|kro|krna|krne|kat|hoga|wala|wali|ji|chahiye|mujhko|mein|nhai|jo)\b/iu',
                ],
                'fallback' => 'hi',
            ],
        ],
    ],

    // Playbooks (capability 'playbooks'). SAMPLE VALUES: statuses, the 24-hour limit and the
    // records are placeholders until the host's own RecordSource and approved wording replace them.
    'playbooks' => [
        'payout_pending' => [
            'category' => 'PAYOUT',
            'patterns' => [
                '/\b(pending|process(ing)?|delay(ed)?|stuck|hold|fail(ed)?|status|when|where|not\s+(yet\s+)?(received|recived|credited|credit|come|reached)|nahi|nahin|nhi|nai|kab|kaha|kahan|atka|ruka)\b/iu',
                '/(नहीं|नही|कब|कहां|कहाँ|पेंडिंग|लंबित|फेल|अटक|स्टेटस)/u',
            ],
            'recent_days' => 7,
            'statuses' => [
                'processing' => [
                    'reply' => 'waiting', 'outcome' => 'pending', 'open' => true,
                    'overdue' => ['minutes' => 1440, 'reply' => 'late', 'outcome' => 'unresolved'],
                ],
                'success'  => ['reply' => 'credited', 'outcome' => 'answered', 'ticket' => 'not_in_bank'],
                'failed'   => ['reply' => 'returned', 'outcome' => 'answered'],
                'declined' => ['reply' => 'returned', 'outcome' => 'answered'],
            ],
            'texts' => [
                'label' => [
                    'en'      => 'Payout :amount, :date',
                    'hi'      => 'पेआउट :amount, :date',
                    'hi-Latn' => 'Payout :amount, :date',
                ],
                'waiting' => [
                    'en'      => "Your payout of **:amount** from :date is **still being processed**.\nIt usually reaches the bank within {{payout_credit_time}}.\nPlease do not send it again while it is processing.",
                    'hi'      => ":date का आपका **:amount** का पेआउट **अभी प्रोसेस हो रहा है**।\nआम तौर पर यह {{payout_credit_time}} में बैंक पहुँच जाता है।\nप्रोसेस होने तक कृपया इसे दोबारा न भेजें।",
                    'hi-Latn' => ":date ka aapka **:amount** ka payout **abhi process ho raha hai**.\nAam taur par yeh {{payout_credit_time}} mein bank pahunch jaata hai.\nProcess hone tak kripya ise dobara na bhejein.",
                ],
                'late' => [
                    'en'      => "Your payout of **:amount** from :date is still being processed, and it is taking **longer than usual**.\nYou can send it to our support team with the button below. The payout details go with it, so you don't need to type them.",
                    'hi'      => ":date का आपका **:amount** का पेआउट अभी प्रोसेस हो रहा है और इसमें **सामान्य से ज़्यादा समय** लग रहा है।\nनीचे दिए बटन से इसे हमारी सपोर्ट टीम को भेजें। पेआउट की जानकारी साथ जाएगी, आपको कुछ लिखना नहीं है।",
                    'hi-Latn' => ":date ka aapka **:amount** ka payout abhi process ho raha hai aur ismein **normal se zyada samay** lag raha hai.\nNeeche diye button se ise hamari support team ko bhejein. Payout ki details saath jayengi, aapko kuch likhna nahi hai.",
                ],
                'credited' => [
                    'en'      => "Your payout of **:amount** from :date was **sent to your bank successfully**.\nBank reference (UTR): :bank_reference\nYour bank can find it with this reference.",
                    'hi'      => ":date का आपका **:amount** का पेआउट **सफलतापूर्वक बैंक को भेज दिया गया है**।\nबैंक रेफ़रेंस (UTR): :bank_reference\nआपका बैंक इस रेफ़रेंस से इसे ढूँढ सकता है।",
                    'hi-Latn' => ":date ka aapka **:amount** ka payout **successfully bank ko bhej diya gaya hai**.\nBank reference (UTR): :bank_reference\nAapka bank is reference se ise dhoond sakta hai.",
                ],
                'not_in_bank' => [
                    'en'      => 'Not in my bank',
                    'hi'      => 'बैंक में नहीं आया',
                    'hi-Latn' => 'Bank mein nahi aaya',
                ],
                'returned' => [
                    'en'      => "Your payout of **:amount** from :date **did not go through**.\nThe amount is back in your wallet, refund reference :refund_reference.\nYou can check your wallet and try again.",
                    'hi'      => ":date का आपका **:amount** का पेआउट **पूरा नहीं हुआ**।\nराशि आपके वॉलेट में वापस आ गई है, रिफ़ंड रेफ़रेंस :refund_reference।\nआप अपना वॉलेट देखकर फिर से कोशिश कर सकते हैं।",
                    'hi-Latn' => ":date ka aapka **:amount** ka payout **poora nahi hua**.\nAmount aapke wallet mein wapas aa gaya hai, refund reference :refund_reference.\nAap apna wallet dekhkar phir se koshish kar sakte hain.",
                ],
            ],
            'samples' => [
                ['id' => 'SAMPLE-1', 'status' => 'processing', 'minutes_ago' => 90, 'details' => ['amount' => '₹5,000.00', 'bank_reference' => null]],
                ['id' => 'SAMPLE-2', 'status' => 'processing', 'minutes_ago' => 2 * 1440, 'details' => ['amount' => '₹12,500.00', 'bank_reference' => null]],
                ['id' => 'SAMPLE-3', 'status' => 'success', 'minutes_ago' => 1500, 'details' => ['amount' => '₹2,000.00', 'bank_reference' => 'SAMPLEUTR0003']],
                ['id' => 'SAMPLE-4', 'status' => 'failed', 'minutes_ago' => 3 * 1440, 'details' => ['amount' => '₹750.00', 'refund_reference' => 'SAMPLEREFUND0004']],
                ['id' => 'SAMPLE-5', 'status' => 'on_hold', 'minutes_ago' => 4 * 1440, 'details' => ['amount' => '₹900.00']],
            ],
        ],
    ],

    'responses' => [
        'faq_choose' => [
            'en'      => 'Is it one of these?',
            'hi'      => 'क्या समस्या इनमें से कोई है?',
            'hi-Latn' => 'Kya problem inmein se koi hai?',
        ],
        'faq_not_meant' => [
            'en'      => 'Not what you meant?',
            'hi'      => 'यह मेरा सवाल नहीं था',
            'hi-Latn' => 'Yeh mera sawaal nahi tha',
        ],
        'faq_not_meant_reply' => [
            'en'      => 'Okay. Please describe the problem in other words, or tell me the exact message you see.',
            'hi'      => 'ठीक है। कृपया समस्या को दूसरे शब्दों में बताइए, या स्क्रीन पर दिख रहा संदेश लिखिए।',
            'hi-Latn' => 'Theek hai. Kripya problem ko doosre shabdon mein bataiye, ya screen par dikh raha message likhiye.',
        ],
        'open_items' => [
            'en'      => 'Is it about one of these?',
            'hi'      => 'क्या यह इनमें से किसी के बारे में है?',
            'hi-Latn' => 'Kya yeh inmein se kisi ke baare mein hai?',
        ],
        'record_choose' => [
            'en'      => 'Which one do you mean?',
            'hi'      => 'आप किसके बारे में पूछ रहे हैं?',
            'hi-Latn' => 'Aap kiske baare mein pooch rahe hain?',
        ],
        'something_else' => [
            'en'      => 'Something else',
            'hi'      => 'कुछ और',
            'hi-Latn' => 'Kuch aur',
        ],
        'something_else_reply' => [
            'en'      => 'Okay. Please tell me what the problem is.',
            'hi'      => 'ठीक है। कृपया अपनी समस्या बताइए।',
            'hi-Latn' => 'Theek hai. Kripya apni samasya bataiye.',
        ],
        'record_unknown' => [
            'en'      => "I can see this record, but I can't tell you more about it. Our support team can check it for you.",
            'hi'      => 'यह रिकॉर्ड मिल गया है, लेकिन इसके बारे में मैं और नहीं बता सकती। हमारी सपोर्ट टीम इसे जाँच सकती है।',
            'hi-Latn' => 'Yeh record mil gaya hai, lekin iske baare mein main aur nahi bata sakti. Hamari support team ise check kar sakti hai.',
        ],
        'record_sample' => [
            'en'      => '(Sample data, not a real record)',
            'hi'      => '(नमूना डेटा, असली रिकॉर्ड नहीं)',
            'hi-Latn' => '(Sample data, asli record nahi)',
        ],
        'empty' => [
            'en'      => 'Please type your question.',
            'hi'      => 'कृपया अपना सवाल लिखिए।',
            'hi-Latn' => 'Kripya apna sawaal likhiye.',
        ],
        'noise' => [
            'en'      => "Sorry, I didn't catch that. Could you describe the problem?",
            'hi'      => 'माफ़ कीजिए, मैं समझ नहीं पाई। कृपया अपनी समस्या बताइए।',
            'hi-Latn' => 'Maaf kijiye, main samajh nahi paayi. Kripya apni samasya bataiye.',
        ],
        'greeting' => [
            'en'      => 'Hi! What can I help you with today?',
            'hi'      => 'नमस्ते! बताइए, मैं आपकी क्या मदद कर सकती हूँ?',
            'hi-Latn' => 'Namaste! Bataiye, main aapki kya madad kar sakti hoon?',
        ],
        'vague' => [
            'en'      => 'Could you tell me a bit more? For example, the service (AEPS, PAN, recharge…) and the exact message you see.',
            'hi'      => 'थोड़ा और बताइए: कौन सी सेवा (AEPS, PAN, रिचार्ज…) और स्क्रीन पर कौन सा संदेश दिख रहा है?',
            'hi-Latn' => 'Thoda aur bataiye: kaun si service (AEPS, PAN, recharge…) aur screen par kaun sa message dikh raha hai?',
        ],
        'abuse_severe' => [
            'en'      => "I'm here to help with technical issues. Please keep the conversation respectful.",
            'hi'      => 'मैं तकनीकी समस्याओं में मदद के लिए हूँ। कृपया सम्मानजनक भाषा का उपयोग करें।',
            'hi-Latn' => 'Main technical samasyaon mein madad ke liye hoon. Kripya sammaan se baat karein.',
        ],
        'escalation' => [
            'en'      => 'Sure, I can pass this to our support team. Use the button below to raise a ticket, or call our helpline for urgent help.',
            'hi'      => 'ज़रूर, मैं इसे हमारी सपोर्ट टीम तक पहुँचा सकती हूँ। टिकट बनाने के लिए नीचे दिया बटन दबाइए, या तुरंत मदद के लिए हमारी हेल्पलाइन पर कॉल करें।',
            'hi-Latn' => 'Zaroor, main ise hamari support team tak pahuncha sakti hoon. Ticket banane ke liye neeche diya button dabaiye, ya turant madad ke liye hamari helpline par call karein.',
        ],
        'escalate_action' => [
            'en'      => 'Raise ticket',
            'hi'      => 'टिकट बनाएं',
            'hi-Latn' => 'Ticket banayein',
        ],
        'tool_not_found' => [
            'en'      => "I couldn't find that reference in your account. Please check the number and try again.",
            'hi'      => 'आपके खाते में यह रेफ़रेंस नहीं मिला। कृपया नंबर जाँचकर फिर से कोशिश करें।',
            'hi-Latn' => 'Aapke account mein yeh reference nahi mila. Kripya number check karke phir se koshish karein.',
        ],
        'tool_failed' => [
            'en'      => "I couldn't check that right now. Please try again in a few minutes.",
            'hi'      => 'अभी इसे जाँच नहीं पाई। कृपया कुछ मिनट बाद फिर से कोशिश करें।',
            'hi-Latn' => 'Abhi ise check nahi kar paayi. Kripya kuch minute baad phir se koshish karein.',
        ],
        'unknown' => [
            'en'      => "Sorry, I don't have an answer for that yet. Our support team can look into it for you.",
            'hi'      => 'माफ़ कीजिए, इस बारे में अभी मेरे पास जानकारी नहीं है। हमारी सपोर्ट टीम इसमें आपकी मदद कर सकती है।',
            'hi-Latn' => 'Maaf kijiye, is baare mein abhi mere paas jaankari nahi hai. Hamari support team ismein aapki madad kar sakti hai.',
        ],
        'unknown_category' => [
            'en'      => "Sorry, I don't have an answer for this **:category** query yet. Our support team can look into it for you.",
            'hi'      => 'माफ़ कीजिए, **:category** से जुड़े इस सवाल की जानकारी अभी मेरे पास नहीं है। हमारी सपोर्ट टीम इसमें आपकी मदद कर सकती है।',
            'hi-Latn' => 'Maaf kijiye, **:category** se jude is sawaal ki jaankari abhi mere paas nahi hai. Hamari support team ismein aapki madad kar sakti hai.',
        ],
        'loop_exit' => [
            'en'      => "I've shared everything I have on this. Our support team can take it from here.",
            'hi'      => 'इस बारे में मेरे पास जितनी जानकारी थी, मैंने बता दी है। आगे हमारी सपोर्ट टीम आपकी मदद कर सकती है।',
            'hi-Latn' => 'Is baare mein mere paas jitni jaankari thi, maine bata di hai. Aage hamari support team aapki madad kar sakti hai.',
        ],
    ],
];
