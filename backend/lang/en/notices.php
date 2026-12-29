<?php

// Each event has a title and a body for the website and email, and one SMS text.
return [
    'greeting' => 'Hello :name,',
    'open' => 'Open ILM',
    'badges' => [2 => 'ID verified', 3 => 'Education verified', 4 => 'Skill verified'],

    'account_approved' => [
        'title' => 'Your account is approved',
        'body' => 'Welcome to ILM. You can use your account now.',
        'sms' => 'ILM: Hello :name, your account is approved. You can log in now.',
    ],
    'account_info_requested' => [
        'title' => 'We need a little more information',
        'body' => 'We could not finish the review of your account yet. Open your account to see what is missing.',
        'sms' => 'ILM: Hello :name, we need a little more information to approve your account. Please log in to see the details.',
    ],
    'account_rejected' => [
        'title' => 'Your account was not approved',
        'body' => 'We reviewed your account and could not approve it. Log in to see the reason.',
        'sms' => 'ILM: Hello :name, we could not approve your account. Please log in to see the reason.',
    ],
    'verification_approved' => [
        'title' => 'You earned the “:badge” badge',
        'body' => 'We checked your documents. Guardians can now see this badge on your profile.',
        'sms' => 'ILM: Hello :name, you earned the ":badge" badge.',
    ],
    'verification_reupload' => [
        'title' => 'Please send your documents again',
        'body' => 'We could not use the documents for “:badge”. Open verification to see why, and send them again.',
        'sms' => 'ILM: Hello :name, please upload clearer documents for ":badge". Log in to see why.',
    ],
    'verification_rejected' => [
        'title' => 'We could not approve “:badge”',
        'body' => 'We checked your documents and could not accept them. Open verification to see the reason.',
        'sms' => 'ILM: Hello :name, we could not approve ":badge". Log in to see why.',
    ],
    'requirement_posted' => [
        'title' => 'We posted your requirement :reference',
        'body' => 'Tutors who fit are being told now. You will see their applications here.',
        'sms' => 'ILM: We posted your tuition requirement :reference. Log in with this number and a one-time code to see who applies.',
    ],
    'area_opened' => [
        'title' => 'ILM is open in your area',
        'body' => 'Your requirement :reference is now with tutors.',
        'sms' => 'ILM: ILM is now open in your area. Your requirement :reference is with tutors.',
    ],
    'new_job' => [
        'title' => 'A new job fits you: :reference',
        'body' => 'See the salary, the fee and the times, and apply if you like it.',
        'sms' => 'ILM: A new tuition job :reference fits your profile. Log in to see it and apply.',
    ],
    'application_received' => [
        'title' => 'A tutor applied for :reference',
        'body' => 'Compare the tutors and add the ones you like to your shortlist.',
        'sms' => 'ILM: A tutor applied for your requirement :reference. Log in to compare and shortlist.',
    ],
    'shortlist_sent' => [
        'title' => 'We picked tutors for :reference',
        'body' => 'Our team chose these tutors for you. Shortlist the ones you like.',
        'sms' => 'ILM: Our team picked tutors for your requirement :reference. Log in to see them.',
    ],
    'suggested' => [
        'title' => 'We suggested you for :reference',
        'body' => 'The guardian can now see your profile. Withdraw if you cannot take the job.',
        'sms' => 'ILM: We suggested you to a guardian for job :reference. Log in to see the details.',
    ],
    'shortlisted' => [
        'title' => 'You are on the shortlist for :reference',
        'body' => 'You and the guardian can see each other’s phone number now. Agree a demo class.',
        'sms' => 'ILM: You are on the shortlist for job :reference. Log in to see the guardian\'s number.',
    ],
    'demo_proposed' => [
        'title' => 'Demo class proposed for :time',
        'body' => 'For :reference. Accept the time or propose another one.',
        'sms' => 'ILM: A demo class is proposed for :time (:reference). Log in to accept or change it.',
    ],
    'demo_accepted' => [
        'title' => 'Demo class agreed: :time',
        'body' => 'For :reference. A guardian must be present during the demo.',
        'sms' => 'ILM: Your demo class is agreed for :time (:reference). A guardian must be present.',
    ],
    'demo_declined' => [
        'title' => 'The demo time does not suit',
        'body' => 'For :reference, :time. Propose another time.',
        'sms' => 'ILM: The demo class at :time (:reference) was declined. Log in to propose another time.',
    ],
    'payment_received' => [
        'title' => 'We received your payment for :order',
        'body' => 'Thank you. Your receipt is ready.',
        'sms' => 'ILM: We received your payment for order :order. Thank you. Log in to see the receipt.',
    ],
    'payment_not_found' => [
        'title' => 'We could not find your bank transfer for :order',
        'body' => 'Check the transaction number and send it again, or choose another way to pay.',
        'sms' => 'ILM: We could not find your bank transfer for order :order. Please log in and check the transaction number.',
    ],
    'refund_approved' => [
        'title' => 'Your refund for :order is on its way',
        'body' => 'The money goes back the way you paid, usually within 3 to 7 days.',
        'sms' => 'ILM: Your refund for order :order is on its way. It usually takes 3 to 7 days.',
    ],
    'refund_declined' => [
        'title' => 'We could not refund :order',
        'body' => 'Open the order to read why.',
        'sms' => 'ILM: We could not refund order :order. Log in to read why.',
    ],
    'placement_proposed' => [
        'title' => 'A guardian wants to start with you: :reference',
        'body' => 'See the salary, the first day and the fee, and accept or decline.',
        'sms' => 'ILM: A guardian chose you for job :reference. Log in to accept and start.',
    ],
    'placement_declined' => [
        'title' => 'The tutor cannot start with :reference',
        'body' => 'Choose another tutor from your shortlist.',
        'sms' => 'ILM: The tutor cannot start with :reference. Log in to choose another tutor.',
    ],
    'placement_started' => [
        'title' => 'Tuition :placement starts',
        'body' => 'You find the first day, the salary and everything else here.',
        'sms' => 'ILM: Tuition :placement starts. We call after the first week to hear how it goes.',
    ],
    'placement_ended' => [
        'title' => 'Tuition :placement has ended',
        'body' => 'Open your placements to see why.',
        'sms' => 'ILM: Tuition :placement has ended. Log in for the details.',
    ],
    'fee_due' => [
        'title' => 'The fee for :placement is due',
        'body' => 'You received your first salary. Please pay ৳:fee in the next days.',
        'sms' => 'ILM: You received the first salary of :placement. The one-time fee is Tk :fee. Log in to pay.',
    ],
    'fee_reminder' => [
        'title' => 'Reminder: the fee for :placement',
        'body' => '৳:fee is due after your first salary. Not paid yet, or something went wrong? Ask for a review.',
        'sms' => 'ILM: Reminder: the fee of Tk :fee for :placement is due after your first salary. Problem? Log in and ask for a review.',
    ],
    'fee_paused' => [
        'title' => 'Your account is paused',
        'body' => 'The fee of ৳:fee for :placement is late. New guardians cannot find you until it is paid.',
        'sms' => 'ILM: The fee of Tk :fee for :placement is late, so your profile is paused. Pay it and you are back at once.',
    ],
    'fee_reviewed' => [
        'title' => 'We decided about the fee for :placement',
        'body' => 'The fee is now ৳:fee. Open your dues to read our answer.',
        'sms' => 'ILM: We reviewed the fee for :placement. It is now Tk :fee. Log in to read our answer.',
    ],
    'review_received' => [
        'title' => 'A guardian reviewed you',
        'body' => 'See the review of :placement.',
        'sms' => 'ILM: A guardian reviewed you.',
    ],
    'report_opened' => [
        'title' => 'New report :report',
        'body' => 'Please answer within 24 hours.',
        'sms' => 'ILM: Serious safety report :report. Please open it now.',
    ],
    'report_resolved' => [
        'title' => 'We answered your report :report',
        'body' => 'Open it to read our answer.',
        'sms' => 'ILM: We answered your report :report. Log in to read it.',
    ],
    'account_suspended' => [
        'title' => 'Your account is closed for now',
        'body' => 'Call our hotline if you think this is a mistake.',
        'sms' => 'ILM: Your account is closed for now. Call our hotline if you think this is a mistake.',
    ],
    'account_reopened' => [
        'title' => 'Your account is open again',
        'body' => 'You can use everything as before.',
        'sms' => 'ILM: Your account is open again. You can log in as before.',
    ],
    'class_joined' => [
        'title' => 'You joined :class',
        'body' => 'Your lessons, notes and tests are here.',
        'sms' => 'ILM: :student joined :class. Log in to see the lessons.',
    ],
    'student_joined' => [
        'title' => ':student joined :class',
        'body' => 'See your student list.',
        'sms' => 'ILM: :student joined :class.',
    ],
    'class_fee_due' => [
        'title' => 'Next month of :class',
        'body' => 'Paid until :day. Pay ৳:fee to keep your seat.',
        'sms' => 'ILM: :class is paid until :day. Please pay Tk :fee to keep the seat.',
    ],
    'class_ended' => [
        'title' => 'Your seat in :class ended',
        'body' => 'You can join again while seats are free.',
        'sms' => 'ILM: Your seat in :class ended because the fee was not paid. You can join again.',
    ],
    'classroom_approved' => [
        'title' => ':class is open',
        'body' => 'Students can join now. Share the link.',
        'sms' => 'ILM: Your classroom :class is approved. Students can join now.',
    ],
    'classroom_declined' => [
        'title' => 'Please change :class',
        'body' => 'Read our answer, change it and send it again.',
        'sms' => 'ILM: Your classroom :class needs a change. Log in to read our answer.',
    ],
    'class_paused' => [
        'title' => ':class is paused',
        'body' => 'The days are added to your paid month.',
        'sms' => 'ILM: :class is paused for now. You will not lose paid days.',
    ],
    'class_resumed' => [
        'title' => ':class goes on',
        'body' => 'See the new lesson times.',
        'sms' => 'ILM: :class goes on. Log in to see the lesson times.',
    ],
    'class_closed' => [
        'title' => ':class was closed',
        'body' => 'We send back the money for the remaining days.',
        'sms' => 'ILM: :class was closed. We send back the money for the remaining days.',
    ],
    'class_opened' => [
        'title' => ':class is open',
        'body' => 'Seats are free now.',
        'sms' => 'ILM: A new batch is open: :class. Join at ilm.com.bd/classes/:slug',
    ],
    'lesson_added' => [
        'title' => 'Extra lesson in :class',
        'body' => ':time',
        'sms' => 'ILM: Extra lesson of :class on :time.',
    ],
    'lesson_cancelled' => [
        'title' => 'A lesson of :class is cancelled',
        'body' => 'The lesson on :time will not take place.',
        'sms' => 'ILM: The lesson of :class on :time is cancelled.',
    ],
    'class_news' => [
        'title' => 'News from :class',
        'body' => ':text',
        'sms' => 'ILM: :class: :text',
    ],
    'teacher_message' => [
        'title' => 'Message from the teacher of :class',
        'body' => ':text',
        'sms' => 'ILM: The teacher of :class writes: :text',
    ],
    'homework_added' => [
        'title' => 'New task in :class',
        'body' => ':title',
        'sms' => 'ILM: New task in :class: :title',
    ],
    'homework_checked' => [
        'title' => 'Your work was checked',
        'body' => ':title in :class',
        'sms' => 'ILM: Your work :title was checked.',
    ],
    'payout_sent' => [
        'title' => 'We sent you ৳:amount',
        'body' => 'Payout :reference is on its way to your account.',
        'sms' => 'ILM: We sent ৳:amount to your account (:reference).',
    ],
    'payout_account_changed' => [
        'title' => 'Your payout account was changed',
        'body' => 'If this was not you, change your password and call us now.',
        'sms' => 'ILM: The account for your payouts was changed. If this was not you, change your password and call us now.',
    ],
    'consult_confirmed' => [
        'title' => 'Session :reference is confirmed',
        'body' => ':time (Bangladesh time). The private room opens 10 minutes before.',
        'sms' => 'ILM: Your session :reference is confirmed: :time. The private room opens 10 minutes before.',
    ],
    'consult_moved' => [
        'title' => 'Session :reference has a new time',
        'body' => ':time (Bangladesh time)',
        'sms' => 'ILM: Your session :reference moved to :time.',
    ],
    'consult_cancelled' => [
        'title' => 'Session :reference is cancelled',
        'body' => 'It was planned for :time. The whole fee goes back to the client.',
        'sms' => 'ILM: Session :reference (:time) is cancelled. The whole fee goes back to the client.',
    ],
    'consult_missed' => [
        'title' => 'Sorry, the expert missed session :reference',
        'body' => 'You get the whole fee back. You can book another time or expert.',
        'sms' => 'ILM: Sorry, the expert missed session :reference. You get the whole fee back.',
    ],
    'consult_soon' => [
        'title' => 'Your session starts soon',
        'body' => 'Session :reference, :time. The private room is open.',
        'sms' => 'ILM: Your session :reference starts at :time. Log in to enter the room.',
    ],
    'consult_plan' => [
        'title' => 'Your written plan is ready',
        'body' => 'The expert wrote a plan for you after session :reference.',
        'sms' => 'ILM: Your written plan of session :reference is ready. Log in to read it.',
    ],
    'consult_decided' => [
        'title' => 'We answered your problem with :reference',
        'body' => 'Please read our answer next to the session.',
        'sms' => 'ILM: We answered your problem with session :reference. Log in to read it.',
    ],
    'consult_warned' => [
        'title' => 'A warning about session :reference',
        'body' => 'A client had a problem and we agreed. Please be on time and professional: more warnings close your profile.',
        'sms' => 'ILM: You got a warning about session :reference. Please log in and read it.',
    ],
    'consultant_verified' => [
        'title' => 'You are a verified expert',
        'body' => 'Clients can find and book you now.',
        'sms' => 'ILM: Your expert profile is verified. Clients can book you now.',
    ],
    'consultant_returned' => [
        'title' => 'Please change something in your expert profile',
        'body' => 'Read our note, change it and send it again.',
        'sms' => 'ILM: Please change something in your expert profile. Log in to read our note.',
    ],
    'consultant_paused' => [
        'title' => 'Your expert profile is paused',
        'body' => 'Clients cannot book new sessions. Please call us.',
        'sms' => 'ILM: Your expert profile is paused. Please call us.',
    ],
    'trial_scheduled' => [
        'title' => 'Your free trial class is booked',
        'body' => ':course, :time (your time). Join here: :link',
        'sms' => 'ILM: Free trial :course, :time (your time). Join: :link',
    ],
    'trial_assigned' => [
        'title' => 'You teach a trial class',
        'body' => ':course, :time (Bangladesh time). Link: :link',
        'sms' => 'ILM: You teach a trial class, :time (Bangladesh time).',
    ],
    'academy_ready' => [
        'title' => 'The classes of :student are ready',
        'body' => 'Pay the first month and the classes start. You see every class in your own time.',
        'sms' => 'ILM: The classes of :student are ready. Log in and pay the first month to start.',
    ],
    'academy_assigned' => [
        'title' => 'You have a new academy student',
        'body' => ':student, :course. The class times are in your list.',
        'sms' => 'ILM: New academy student: :student, :course.',
    ],
    'academy_fee_due' => [
        'title' => 'Time to renew the classes of :student',
        'body' => 'The paid month ends on :day. Classes that are left stay yours.',
        'sms' => 'ILM: The paid month of :student ends on :day. Log in to renew.',
    ],
    'academy_changed' => [
        'title' => 'The classes of :student changed',
        'body' => 'There is a new teacher, time or link. Please look at the new times.',
        'sms' => 'ILM: The teacher, time or link of :student changed. Please log in and look.',
    ],
    'academy_class_moved' => [
        'title' => 'The class of :student has a new time',
        'body' => ':time (your time)',
        'sms' => 'ILM: The class of :student moved to :time (your time).',
    ],
    'academy_class_cancelled' => [
        'title' => 'The class of :student is cancelled',
        'body' => ':time. The class is not lost: another one was added at the end.',
        'sms' => 'ILM: The class of :student, :time, is cancelled. Another one was added at the end.',
    ],
    'academy_class_returned' => [
        'title' => 'The teacher missed a class of :student',
        'body' => 'We are sorry. You get this class back: another one was added at the end.',
        'sms' => 'ILM: Sorry, the teacher missed a class of :student. Another one was added at the end.',
    ],
    'academy_reported' => [
        'title' => 'New progress report of :student',
        'body' => 'The teacher wrote how :student is doing in :course.',
        'sms' => 'ILM: A new progress report of :student is ready. Log in to read it.',
    ],
    'waitlist_opened' => [
        'title' => 'ILM is open in :area',
        'body' => 'You can post your requirement now.',
        'sms' => 'ILM: We are open in :area now. Post what you need and get verified tutors: ilm.com.bd/post-requirement',
    ],
    'campaign' => [
        'title' => 'News from ILM',
        'body' => ':text',
        'sms' => 'ILM: :text :link',
    ],
    'referral_reward' => [
        'title' => 'You earned ৳:amount for a referral',
        'body' => 'Somebody you invited started a tuition. You get the money with the next payout.',
        'sms' => 'ILM: Thank you! You earned ৳:amount because somebody you invited started a tuition. It comes with the next payout.',
    ],
    'referral_credit' => [
        'title' => 'You got ৳:amount credit',
        'body' => 'Somebody you invited started a tuition. The credit is used by itself when you buy assisted matching.',
        'sms' => 'ILM: Thank you! You got ৳:amount credit for assisted matching because somebody you invited started a tuition.',
    ],
];
