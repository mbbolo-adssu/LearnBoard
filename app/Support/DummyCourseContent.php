<?php

namespace App\Support;

use App\Models\Course;

/**
 * Sample (dummy) content for courses other than ITCC 100: quizzes and exams with questions, activities with the
 * sentences students might write, online classes, announcements and final-project team ideas.
 * Everything here is invented for testing; no real student or class data.
 *
 * Quizzes: [title, week, category, [[prompt, options, answer], …]]
 * Activities: [title, week, category, instructions, sentence pool]
 */
class DummyCourseContent
{
    public static function for(string $code): array
    {
        return match (strtoupper(trim($code))) {
            'GE 13' => self::livingInTheItEra(),
            'GE 5' => self::ethics(),
            'ITPC 113' => self::technopreneurship(),
            default => [],
        };
    }

    private const TF = ['True', 'False'];

    private static function livingInTheItEra(): array
    {
        $tf = self::TF;

        return [
            'meetings' => [[0, 'LEC'], [3, 'LEC']],
            'quizzes' => [
                ['Quiz 1: Introduction to ICT', 2, 'quiz', [
                    ['ICT stands for…', ['Information and Communication Technology', 'Internet and Computer Technology', 'Information and Computer Training', 'Integrated Communication Tools'], 'Information and Communication Technology'],
                    ['A smartphone is an example of an ICT device.', $tf, 'True'],
                    ['Which is NOT a part of ICT?', ['A wooden chair', 'Radio', 'Mobile phone', 'Computer'], 'A wooden chair'],
                    ['The Philippines is often called the "social media capital of the world" because of its high social media use.', $tf, 'True'],
                    ['Which device was the first electronic general-purpose computer?', ['ENIAC', 'iPhone', 'Abacus', 'Calculator'], 'ENIAC'],
                ]],
                ['Quiz 2: The Web and the Internet', 4, 'quiz', [
                    ['Web 1.0 is best described as…', ['Read-only web pages', 'Social media and sharing', 'The semantic web', 'Virtual reality'], 'Read-only web pages'],
                    ['Web 2.0 lets users create and share content.', $tf, 'True'],
                    ['Who invented the World Wide Web?', ['Tim Berners-Lee', 'Bill Gates', 'Steve Jobs', 'Mark Zuckerberg'], 'Tim Berners-Lee'],
                    ['The Internet is a network of networks.', $tf, 'True'],
                    ['A web browser is used to…', ['View web pages', 'Type letters offline', 'Repair hardware', 'Charge a phone'], 'View web pages'],
                ]],
                ['Quiz 3: Netiquette and Digital Citizenship', 6, 'quiz', [
                    ['Typing a whole message in CAPITAL LETTERS online is read as…', ['Shouting', 'Being polite', 'Being formal', 'Whispering'], 'Shouting'],
                    ['Your digital footprint is the trail of data you leave online.', $tf, 'True'],
                    ['Before sharing a news story online you should…', ['Check if it is true', 'Share it right away', 'Add your own facts', 'Change the headline'], 'Check if it is true'],
                    ['Posting someone\'s photo without their permission is good netiquette.', $tf, 'False'],
                    ['Which is a sign of a fake news site?', ['No author and a sensational headline', 'A named author and sources', 'An official .gov.ph address', 'A correction policy'], 'No author and a sensational headline'],
                ]],
                ['Quiz 4: Cybercrime and the Law', 7, 'quiz', [
                    ['The Cybercrime Prevention Act of 2012 is…', ['RA 10175', 'RA 10173', 'RA 8293', 'RA 9165'], 'RA 10175'],
                    ['Online libel is covered by the Cybercrime Prevention Act.', $tf, 'True'],
                    ['Getting into a computer system without permission is called…', ['Illegal access (hacking)', 'Netiquette', 'Encryption', 'Backup'], 'Illegal access (hacking)'],
                    ['The Data Privacy Act of 2012 is RA 10173.', $tf, 'True'],
                    ['Stealing a person\'s identity online to pretend to be them is…', ['Identity theft', 'Blogging', 'Streaming', 'Tagging'], 'Identity theft'],
                ]],
                ['Midterm Examination', Course::MIDTERM_EXAM_WEEK, 'exam', [
                    ['ICT includes both computers and communication devices.', $tf, 'True'],
                    ['Which web era is described as the "semantic" or intelligent web?', ['Web 3.0', 'Web 1.0', 'Web 2.0', 'Web 0.5'], 'Web 3.0'],
                    ['Which is an example of Web 2.0?', ['A blog with comments', 'A printed newspaper', 'A fax machine', 'A static brochure page'], 'A blog with comments'],
                    ['Netiquette means…', ['Good manners online', 'A network cable', 'An Internet provider', 'A web browser'], 'Good manners online'],
                    ['Cyberbullying can be reported to school authorities and the police.', $tf, 'True'],
                    ['RA 10175 punishes…', ['Cybercrimes such as hacking and online fraud', 'Traffic violations', 'Tax evasion only', 'Illegal fishing'], 'Cybercrimes such as hacking and online fraud'],
                    ['A strong password should be at least…', ['12 characters with a mix of types', '4 numbers', 'Your birthday', 'Your name'], '12 characters with a mix of types'],
                    ['Phishing tries to trick you into giving personal information.', $tf, 'True'],
                    ['Who should you contact if you receive an urgent message "from your bank"?', ['The bank through its official hotline', 'The sender by replying', 'Your friends on social media', 'No one; click the link'], 'The bank through its official hotline'],
                    ['Personal information under the Data Privacy Act includes your full name and address.', $tf, 'True'],
                ]],
                ['Quiz 5: Intellectual Property', 11, 'quiz', [
                    ['The Intellectual Property Code of the Philippines is…', ['RA 8293', 'RA 10175', 'RA 10173', 'RA 7610'], 'RA 8293'],
                    ['Copyright protects original creative works like songs and books.', $tf, 'True'],
                    ['A logo or brand name is protected by a…', ['Trademark', 'Patent', 'Copyright only', 'Permit'], 'Trademark'],
                    ['Using a song in your video is always allowed if you credit the artist.', $tf, 'False'],
                    ['A new invention is protected by a…', ['Patent', 'Trademark', 'Business permit', 'Receipt'], 'Patent'],
                ]],
                ['Quiz 6: IT in Society', 13, 'quiz', [
                    ['Buying and selling online is called…', ['E-commerce', 'E-waste', 'E-learning', 'E-mail'], 'E-commerce'],
                    ['Telemedicine lets doctors consult patients remotely.', $tf, 'True'],
                    ['Learning through online platforms is called…', ['E-learning', 'E-commerce', 'E-banking', 'E-waste'], 'E-learning'],
                    ['Old phones and computers thrown away are called…', ['E-waste', 'E-books', 'E-cash', 'E-mail'], 'E-waste'],
                    ['Too much screen time can affect sleep and health.', $tf, 'True'],
                ]],
                ['Quiz 7: Emerging Technologies', 15, 'quiz', [
                    ['Machines that can learn and make decisions are part of…', ['Artificial intelligence', 'Netiquette', 'Web 1.0', 'E-waste'], 'Artificial intelligence'],
                    ['The Internet of Things connects everyday objects to the Internet.', $tf, 'True'],
                    ['A fully computer-generated world you enter with a headset is…', ['Virtual reality', 'Augmented reality', 'Cloud storage', 'Blockchain'], 'Virtual reality'],
                    ['AI tools are always correct, so their answers need no checking.', $tf, 'False'],
                    ['Storing files on servers you reach over the Internet is…', ['Cloud computing', 'Local storage', 'Printing', 'Faxing'], 'Cloud computing'],
                ]],
                ['Final Examination', Course::FINAL_EXAM_WEEK, 'exam', [
                    ['Copyright gives the creator the right to decide who may copy the work.', $tf, 'True'],
                    ['Which law protects inventions, trademarks and copyright in the Philippines?', ['RA 8293', 'RA 10175', 'RA 9003', 'RA 10173'], 'RA 8293'],
                    ['Online shopping platforms are an example of…', ['E-commerce', 'E-waste', 'Netiquette', 'Hacking'], 'E-commerce'],
                    ['Proper e-waste disposal keeps toxic metals out of soil and water.', $tf, 'True'],
                    ['Which is an IoT device?', ['A smart thermostat', 'A paper notebook', 'A wooden table', 'A printed map'], 'A smart thermostat'],
                    ['Using AI for a school paper responsibly means…', ['Checking its output and saying you used it', 'Copying it word for word', 'Hiding that you used it', 'Sharing classmates\' data with it'], 'Checking its output and saying you used it'],
                    ['The digital divide is the gap between people with and without access to technology.', $tf, 'True'],
                    ['Which practice supports digital wellness?', ['Taking screen breaks', 'Scrolling until 3 a.m.', 'Sharing passwords', 'Ignoring privacy settings'], 'Taking screen breaks'],
                    ['A deepfake is…', ['A fake video or audio made with AI', 'A deep-sea cable', 'An antivirus', 'A search engine'], 'A fake video or audio made with AI'],
                    ['Telemedicine is IT used in health care.', $tf, 'True'],
                ]],
            ],
            'activities' => [
                ['Assignment 1: My ICT Timeline', 2, 'assignment', 'List five ICT devices you have used since childhood and how each changed the way you communicate.', [
                    'The first ICT device I used was our family radio, which we listened to for news.', 'In elementary school I used a basic mobile phone to text my parents.', 'In high school I got a smartphone and started using social media.', 'During the pandemic I used a laptop for online classes.', 'Each device made communication faster and more personal.', 'Today I can talk to relatives abroad through video calls for free.']],
                ['Performance Task: Web 1.0 to Web 3.0 Comparison', 4, 'performance_task', 'Compare Web 1.0, 2.0 and 3.0 in a table with examples of websites from each.', [
                    'Web 1.0 pages were mostly static and read-only, like early company brochures.', 'Web 2.0 lets users comment, share and create, like blogs and social media.', 'Web 3.0 aims to understand meaning so computers can help us find what we need.', 'Search engines that answer questions directly show the move toward Web 3.0.', 'Each stage gave users more control over content.', 'The risk is that more sharing also means more personal data online.']],
                ['Assignment 2: My Digital Footprint Audit', 6, 'assignment', 'Search your own name online and list what you find. Write what you will keep, change or remove.', [
                    'When I searched my name I found my old social media profile and a school contest result.', 'Some of my old posts were public and showed my school and town.', 'I changed my profile to friends-only and removed my birthday.', 'I deleted two old accounts I no longer use.', 'Employers may check our online profiles, so I want mine to be professional.', 'I learned that a digital footprint stays even after deleting a post.']],
                ['Infographic: Netiquette Rules for Students', 7, 'project', 'Make a one-page infographic with ten netiquette rules for the class group chat.', [
                    'Be respectful even when you disagree.', 'Do not type in all caps because it looks like shouting.', 'Do not share screenshots of private chats without permission.', 'Check facts before sharing news.', 'Keep messages short and on topic.', 'Respect people\'s time: avoid messaging late at night.']],
                ['Case Study: A Cybercrime in the News', 11, 'project', 'Pick a reported cybercrime case in the Philippines. Explain what happened, which law applies and how it could have been prevented.', [
                    'The case involved a fake online seller who collected payments and never delivered.', 'This is computer-related fraud under RA 10175.', 'The victims were found through social media posts.', 'Buyers could have checked reviews and used cash on delivery.', 'The police cybercrime unit traced the seller through the payment account.', 'Reporting quickly helps the authorities stop the scam.']],
                ['Performance Task: Copyright-Safe Multimedia Poster', 13, 'performance_task', 'Make a poster on a social issue using only your own images or properly licensed ones. List every source and its license.', [
                    'All the photos on my poster were taken by me with my phone.', 'The icons come from a free library under a Creative Commons license.', 'I wrote the license and source of each icon at the bottom.', 'I learned that "found on Google" does not mean free to use.', 'Fair use is narrow, so it is safer to ask permission or use licensed works.', 'Giving credit is not the same as having permission.']],
                ['Group Presentation: IT in Philippine Society', 15, 'project', 'Present how IT is changing one sector in the Philippines: education, health, government, business or agriculture.', [
                    'Online government services now let citizens apply for IDs and permits.', 'E-wallets made sending money to provinces easy and cheap.', 'Telemedicine helped patients in far barangays see doctors.', 'Farmers use apps to check prices before selling their harvest.', 'Slow Internet in rural areas still limits these benefits.', 'Digital skills training is needed so no one is left behind.']],
                ['Final Project: Digital Wellness Campaign', 17, 'project', 'With your team, plan and run a short digital wellness campaign for students and report the results.', [
                    'Our campaign is called "Unplug for an Hour".', 'We asked students to put their phones away for one hour every evening.', 'We shared tips on screen breaks and sleep through the class page.', 'Thirty students joined and logged their screen time for a week.', 'Most reported better sleep and less stress.', 'We will repeat the campaign during exam week.']],
                ['Reflection Paper: Living in the IT Era', 17, 'project', 'Write 500 words on how living in the IT era has shaped your life and what you will do to use technology wisely.', [
                    'Technology connects me with my family and helps me study.', 'It also distracts me when I spend too long on social media.', 'I learned to protect my personal data and think before I post.', 'I want to use technology to help my community, not just to entertain myself.', 'Being a responsible digital citizen is a daily choice.', 'In the future I will keep learning new tools while staying critical of what I read online.']],
            ],
            'project_title' => 'Final Project: Digital Wellness Campaign',
            'live' => [[2, 'Online lecture: History of ICT', 'meet'], [5, 'Consultation: Digital footprint audit', 'zoom'], [8, 'Midterm exam review', 'meet'],
                [12, 'Online lecture: Intellectual property', 'zoom'], [16, 'Final project consultation', 'meet'], [17, 'Final exam review', 'zoom']],
            'announcements' => [
                [1, 0, 'Welcome to GE 13: Living in the IT Era!', "Welcome! This course is about how information technology shapes our lives, our society and our choices.\n\nGrading: Midterm 40%, Final term 60%.\n\nClass rules:\n- Be on time. Three lates count as one absence.\n- Keep phones on silent during lectures.\n- Ask questions in the Discussion tab so everyone benefits.", 'normal', true],
                [4, 1, 'Reading for next week: The Web and the Internet', 'Please read the handout on Web 1.0, 2.0 and 3.0 before Thursday. We will compare examples in class.', 'normal', false],
                [8, 3, 'Midterm examination next week (Week 9)', "The midterm covers ICT, the Web, netiquette and cybercrime law.\n\nBring a black or blue pen and your school ID. No phones during the exam.", 'important', false],
                [13, 2, 'No classes on Monday: university event', 'Classes are suspended on Monday for the university foundation day. The Monday lecture notes are posted; read them before Thursday.', 'normal', false],
                [17, 3, 'Final examination next week (Week 18)', 'The final exam covers intellectual property, IT in society and emerging technologies. Submit your campaign report before exam week.', 'important', false],
                [18, 6, 'Final grades are being computed', 'Thank you for a good semester. Check your grades in the Grades tab.', 'normal', false],
            ],
            'prep' => [[3, 'Reserve the AVR for the documentary viewing', 3, 'Done', 'AVR booked for Week 4.'], [4, 'Prepare the cybercrime case files for the group activity', 0, 'Done', 'Eight news cases printed.']],
            'projects' => [
                ['Agila', 'Unplug for an Hour', 'An evening screen-time challenge for first-year students.'],
                ['Narra', 'Fact-check Friday', 'A weekly post that checks one viral claim.'],
                ['Tarsier', 'Password Clinic', 'A booth that helps students set up strong passwords and two-step verification.'],
                ['Sampaguita', 'E-waste Drop-off Drive', 'Collect old phones and chargers for proper recycling.'],
                ['Kalamansi', 'Kind Comments Week', 'A campaign against cyberbullying in class group chats.'],
                ['Mangga', 'Privacy Settings 101', 'Short videos on locking down social media accounts.'],
                ['Pili', 'Scam Alert Board', 'A board of common online scams and how to spot them.'],
                ['Durian', 'Sleep Before Scroll', 'Tips and reminders for healthier phone use at night.'],
            ],
        ];
    }

    private static function ethics(): array
    {
        $tf = self::TF;

        return [
            'meetings' => [[1, 'LEC'], [4, 'LEC']],
            'quizzes' => [
                ['Quiz 1: Moral and Non-moral Standards', 2, 'quiz', [
                    ['Rules about right and wrong that deal with serious harm or benefit are…', ['Moral standards', 'Rules of etiquette', 'Fashion trends', 'Game rules'], 'Moral standards'],
                    ['Rules of etiquette are non-moral standards.', $tf, 'True'],
                    ['A situation where a person must choose between two morally conflicting options is a…', ['Moral dilemma', 'Moral holiday', 'Personal taste', 'Legal case'], 'Moral dilemma'],
                    ['Choosing between two flavors of ice cream is a moral dilemma.', $tf, 'False'],
                    ['Moral standards are said to override…', ['Self-interest', 'Nothing', 'Only laws', 'Only religion'], 'Self-interest'],
                ]],
                ['Quiz 2: Culture and Moral Behavior', 4, 'quiz', [
                    ['The view that right and wrong depend only on one\'s culture is…', ['Cultural relativism', 'Utilitarianism', 'Virtue ethics', 'Deontology'], 'Cultural relativism'],
                    ['"Bayanihan" is a Filipino value of community cooperation.', $tf, 'True'],
                    ['"Utang na loob" refers to…', ['A debt of gratitude', 'A bank loan', 'Shame', 'Hospitality'], 'A debt of gratitude'],
                    ['Cultural relativism makes it hard to criticize harmful practices of other cultures.', $tf, 'True'],
                    ['Which Filipino trait can lead to avoiding needed confrontation?', ['Pakikisama', 'Sipag', 'Tiyaga', 'Pagkamalikhain'], 'Pakikisama'],
                ]],
                ['Quiz 3: The Moral Agent and Feelings', 6, 'quiz', [
                    ['A person who can act morally and be held responsible is a…', ['Moral agent', 'Bystander', 'Moral object', 'Witness'], 'Moral agent'],
                    ['According to David Hume, morality is grounded in…', ['Feelings or sentiment', 'Pure reason only', 'The law', 'Religion only'], 'Feelings or sentiment'],
                    ['Impartiality means giving equal weight to everyone\'s interests.', $tf, 'True'],
                    ['Feelings can help moral decisions but may also be biased.', $tf, 'True'],
                    ['Reason in ethics helps us…', ['Weigh arguments and check consistency', 'Ignore others', 'Act on impulse', 'Avoid decisions'], 'Weigh arguments and check consistency'],
                ]],
                ['Quiz 4: The Seven-Step Moral Reasoning Model', 7, 'quiz', [
                    ['The seven-step model for ethical decisions is attributed to…', ['Scott Rae', 'Immanuel Kant', 'Aristotle', 'John Rawls'], 'Scott Rae'],
                    ['The first step of the model is to gather the facts.', $tf, 'True'],
                    ['Which step comes after identifying the ethical issues?', ['Identify the principles that have a bearing on the case', 'Make a decision', 'Ignore the stakeholders', 'Post on social media'], 'Identify the principles that have a bearing on the case'],
                    ['Listing the alternatives is part of the model.', $tf, 'True'],
                    ['The last step of the model is to…', ['Make a decision', 'Gather the facts', 'List the alternatives', 'Ask a friend'], 'Make a decision'],
                ]],
                ['Midterm Examination', Course::MIDTERM_EXAM_WEEK, 'exam', [
                    ['Which is a moral standard?', ['Do not steal', 'Chew with your mouth closed', 'Wear black to formal events', 'Do not wear white after Labor Day'], 'Do not steal'],
                    ['A moral dilemma has at least two options, each with moral weight.', $tf, 'True'],
                    ['Ethics is the study of…', ['Right and wrong conduct', 'Weather patterns', 'Numbers', 'Grammar'], 'Right and wrong conduct'],
                    ['Cultural relativism says there are universal moral rules for all cultures.', $tf, 'False'],
                    ['Hiya, in Filipino culture, is closest to…', ['A sense of shame or propriety', 'Hard work', 'Generosity', 'Courage'], 'A sense of shame or propriety'],
                    ['Who said "reason is, and ought only to be, the slave of the passions"?', ['David Hume', 'Immanuel Kant', 'Plato', 'John Stuart Mill'], 'David Hume'],
                    ['Impartiality is a requirement of moral reasoning.', $tf, 'True'],
                    ['In the seven-step model, people affected by the decision are called…', ['Stakeholders', 'Spectators', 'Agents only', 'Judges'], 'Stakeholders'],
                    ['A moral agent must be able to…', ['Choose freely and understand the act', 'Only obey orders', 'Act without thinking', 'Avoid all choices'], 'Choose freely and understand the act'],
                    ['Filipino values are always morally right because they are part of our culture.', $tf, 'False'],
                ]],
                ['Quiz 5: Virtue Ethics and Natural Law', 11, 'quiz', [
                    ['Virtue ethics is most associated with…', ['Aristotle', 'Jeremy Bentham', 'Immanuel Kant', 'John Rawls'], 'Aristotle'],
                    ['For Aristotle, virtue is a mean between two extremes.', $tf, 'True'],
                    ['Courage is the mean between cowardice and…', ['Rashness', 'Kindness', 'Honesty', 'Patience'], 'Rashness'],
                    ['Natural law theory is associated with Thomas Aquinas.', $tf, 'True'],
                    ['The final goal of human life for Aristotle is…', ['Eudaimonia (flourishing)', 'Wealth', 'Fame', 'Power'], 'Eudaimonia (flourishing)'],
                ]],
                ['Quiz 6: Kant and Utilitarianism', 13, 'quiz', [
                    ['"Act only according to that maxim you can will as a universal law" is Kant\'s…', ['Categorical imperative', 'Golden mean', 'Greatest happiness principle', 'Veil of ignorance'], 'Categorical imperative'],
                    ['For Kant, the consequences decide whether an act is right.', $tf, 'False'],
                    ['Utilitarianism judges actions by…', ['Their consequences for overall happiness', 'Duty alone', 'Character alone', 'Tradition'], 'Their consequences for overall happiness'],
                    ['John Stuart Mill said some pleasures are higher than others.', $tf, 'True'],
                    ['Who founded classical utilitarianism?', ['Jeremy Bentham', 'Aristotle', 'Thomas Aquinas', 'David Hume'], 'Jeremy Bentham'],
                ]],
                ['Quiz 7: Justice, Rights and Globalization', 15, 'quiz', [
                    ['The "veil of ignorance" is a thought experiment of…', ['John Rawls', 'Aristotle', 'Kant', 'Bentham'], 'John Rawls'],
                    ['Rights theory says some things may not be done to people even for a good result.', $tf, 'True'],
                    ['Fair distribution of benefits and burdens in society is…', ['Distributive justice', 'Retribution', 'Charity only', 'Etiquette'], 'Distributive justice'],
                    ['Globalization raises ethical questions about labor and the environment.', $tf, 'True'],
                    ['Fair trade aims to…', ['Pay producers a fair price', 'Lower all wages', 'Ban exports', 'Avoid taxes'], 'Pay producers a fair price'],
                ]],
                ['Final Examination', Course::FINAL_EXAM_WEEK, 'exam', [
                    ['A virtuous person, for Aristotle, acts from settled good habits.', $tf, 'True'],
                    ['Treating people only as a means to an end violates Kant\'s…', ['Humanity formula', 'Golden mean', 'Utility principle', 'Natural selection'], 'Humanity formula'],
                    ['Which theory would approve an act that brings the greatest good for the greatest number?', ['Utilitarianism', 'Deontology', 'Virtue ethics', 'Egoism'], 'Utilitarianism'],
                    ['Natural law holds that we should preserve life and seek the truth.', $tf, 'True'],
                    ['Rawls\' first principle of justice gives each person…', ['Equal basic liberties', 'Equal income', 'The same job', 'No rights'], 'Equal basic liberties'],
                    ['A criticism of utilitarianism is that it may sacrifice the few for the many.', $tf, 'True'],
                    ['Honesty, courage and temperance are examples of…', ['Virtues', 'Vices', 'Laws', 'Contracts'], 'Virtues'],
                    ['Which question would a Kantian ask first?', ['Could everyone act on this rule?', 'Will this make the most people happy?', 'What would make me popular?', 'What is cheapest?'], 'Could everyone act on this rule?'],
                    ['Globalization only has economic effects, not ethical ones.', $tf, 'False'],
                    ['The millennial generation\'s ethical challenges include…', ['Online privacy and consumerism', 'Only farming', 'Only space travel', 'None at all'], 'Online privacy and consumerism'],
                ]],
            ],
            'activities' => [
                ['Assignment 1: A Moral Dilemma I Faced', 2, 'assignment', 'Describe a moral dilemma you faced. What were the options and what did you choose?', [
                    'My classmate asked me to let him copy my answers during a quiz.', 'I wanted to help my friend, but I also knew cheating was wrong.', 'I chose to say no and offered to study with him instead.', 'He was upset at first but later thanked me.', 'I learned that helping someone sometimes means saying no.', 'Moral dilemmas are hard because both sides matter to us.']],
                ['Performance Task: Filipino Values Analysis', 4, 'performance_task', 'Choose two Filipino values. Show one situation where each helps moral living and one where it can lead to wrong choices.', [
                    'Bayanihan shows our strength when neighbors help rebuild after a typhoon.', 'Pakikisama keeps peace in a group but can make us stay quiet about wrongdoing.', 'Utang na loob builds lasting gratitude between families.', 'It becomes a problem when it is used to ask for favors in public office.', 'Our values are good when guided by reason and fairness.', 'Culture shapes us, but we are still responsible for our choices.']],
                ['Assignment 2: Feelings versus Reason', 6, 'assignment', 'Write about a decision you made from feelings. Would reason have led you to the same choice?', [
                    'I lent money to a friend because I felt sorry for her.', 'Reason told me she had not paid back her last loan.', 'My feelings made me kind, but reason would have made me careful.', 'Hume reminds us that feelings move us to act.', 'Kant reminds us that our actions should follow principles.', 'The best choices use both the heart and the mind.']],
                ['Case Study: Applying the Seven-Step Model', 7, 'project', 'Apply Scott Rae\'s seven steps to a given case: a student who finds a wallet with money and an ID.', [
                    'The facts: the wallet has 3,000 pesos and the owner\'s school ID.', 'The ethical issue is honesty versus personal gain.', 'The principles are honesty, fairness and respect for property.', 'The alternatives are keeping it, returning it, or giving it to the guard.', 'Returning it respects the owner and builds trust in the community.', 'The decision: return the wallet through the student affairs office.']],
                ['Performance Task: Virtue Journal', 11, 'performance_task', 'For one week, record one virtue you practiced each day and one moment you fell short.', [
                    'Monday: I was patient with my younger brother during his homework.', 'Tuesday: I fell short when I gossiped about a classmate.', 'Wednesday: I showed courage by speaking up for a classmate being teased.', 'Thursday: I practiced temperance by limiting my phone use.', 'Aristotle says virtue grows by practice, and I noticed that.', 'Keeping a journal made me more aware of my habits.']],
                ['Debate: Utilitarianism versus Kant', 13, 'project', 'In teams, debate a case (lying to protect a friend) from a utilitarian and a Kantian position.', [
                    'The utilitarian side said the lie brings more happiness to more people.', 'The Kantian side said lying can never be a universal law.', 'Kant would say we must respect the truth even when it is hard.', 'Mill would ask about the long-term effects of losing trust.', 'Both theories helped us see different sides of the case.', 'Our class agreed that honesty with kindness is the best path.']],
                ['Group Presentation: Ethics in the Global Village', 15, 'project', 'Present an ethical issue of globalization: fast fashion, overseas work, online labor, or climate change.', [
                    'Fast fashion makes clothes cheap but often pays workers very little.', 'Many garment workers work long hours in unsafe factories.', 'Rawls would ask if we would accept this if we did not know our place.', 'Consumers can choose fewer, longer-lasting clothes.', 'Companies should be open about their supply chains.', 'Global problems need choices from individuals and governments.']],
                ['Final Project: Community Ethics Advocacy', 17, 'project', 'With your team, run a small advocacy on one ethical issue in your community and report what happened.', [
                    'Our advocacy is about honesty in the school canteen\'s "honesty store".', 'We found that some students take items without paying.', 'We made posters and talked to classes about trust.', 'After two weeks, the missing items went down.', 'Students said they felt proud to keep the store running.', 'We learned that small actions can build a culture of honesty.']],
                ['Reflection Paper: My Ethical Framework', 17, 'project', 'Write 500 words on which ethical theory best guides your life and why.', [
                    'Virtue ethics speaks to me because it is about who I become.', 'Kant reminds me to respect every person, not to use them.', 'Utilitarianism helps when a decision affects many people.', 'No single theory answers every case.', 'I want to be honest, fair and kind, even when no one is watching.', 'This course helped me think before I act.']],
            ],
            'project_title' => 'Final Project: Community Ethics Advocacy',
            'live' => [[2, 'Online lecture: What is ethics?', 'meet'], [5, 'Consultation: Filipino values paper', 'zoom'], [8, 'Midterm exam review', 'meet'],
                [12, 'Online lecture: Kant and the categorical imperative', 'zoom'], [16, 'Advocacy project consultation', 'meet'], [17, 'Final exam review', 'zoom']],
            'announcements' => [
                [1, 0, 'Welcome to GE 5: Ethics!', "Welcome! In this course we learn to reason about right and wrong and to make sound moral decisions.\n\nGrading: Midterm 40%, Final term 60%.\n\nClass rules:\n- Respect every opinion during discussions.\n- Be on time. Three lates count as one absence.\n- Cite your sources in every paper.", 'normal', true],
                [5, 1, 'Reminder: Filipino values paper due Sunday', 'Your Filipino Values Analysis is due this Sunday at 11:59 PM. Use real situations, not only definitions.', 'normal', false],
                [8, 3, 'Midterm examination next week (Week 9)', "The midterm covers moral standards, culture, the moral agent, feelings and the seven-step model.\n\nBring a black or blue pen and your school ID.", 'important', false],
                [12, 2, 'Debate teams posted', 'The debate teams for Utilitarianism versus Kant are posted on the course board. Prepare your opening statements.', 'normal', false],
                [17, 3, 'Final examination next week (Week 18)', 'The final exam covers virtue ethics, natural law, Kant, utilitarianism, justice and globalization.', 'important', false],
                [18, 6, 'Final grades are being computed', 'Thank you for the thoughtful discussions this semester. Check your grades in the Grades tab.', 'normal', false],
            ],
            'prep' => [[3, 'Prepare the case packets for the moral dilemma discussion', 3, 'Done', 'Six cases, one per group.'], [11, 'Set up the debate teams and topics', 0, 'Done', 'Eight teams, two sides each.']],
            'projects' => [
                ['Agila', 'Honesty Store Revival', 'Bring back trust in the school canteen\'s honesty store.'],
                ['Narra', 'Respect in Group Chats', 'Guidelines and posters against online shaming.'],
                ['Tarsier', 'Fair Play in Sports Fest', 'A pledge for honest and fair competition.'],
                ['Sampaguita', 'Clean as You Go', 'Responsibility for shared spaces on campus.'],
                ['Kalamansi', 'Say No to Cheating', 'A peer study program instead of copying.'],
                ['Mangga', 'Kind Words Wall', 'A wall of messages that build each other up.'],
                ['Pili', 'Fair Fashion Choices', 'Learn where our clothes come from.'],
                ['Durian', 'Return Lost Items', 'A lost and found drive that rewards honesty.'],
            ],
        ];
    }

    private static function technopreneurship(): array
    {
        $tf = self::TF;

        return [
            'meetings' => [[2, 'LEC'], [4, 'LEC']],
            'quizzes' => [
                ['Quiz 1: Entrepreneurship and Technopreneurship', 2, 'quiz', [
                    ['Technopreneurship combines technology and…', ['Entrepreneurship', 'Agriculture only', 'Politics', 'Tourism only'], 'Entrepreneurship'],
                    ['A technopreneur builds a business around a technology-based product or service.', $tf, 'True'],
                    ['Which is a trait of a successful entrepreneur?', ['Willingness to take calculated risks', 'Avoiding all change', 'Waiting for orders', 'Fear of failure'], 'Willingness to take calculated risks'],
                    ['A startup is a young company searching for a repeatable business model.', $tf, 'True'],
                    ['Which Philippine law supports innovative startups?', ['RA 11337 (Innovative Startup Act)', 'RA 10173', 'RA 9003', 'RA 8293'], 'RA 11337 (Innovative Startup Act)'],
                ]],
                ['Quiz 2: Opportunity and Design Thinking', 4, 'quiz', [
                    ['The first stage of design thinking is…', ['Empathize', 'Prototype', 'Test', 'Launch'], 'Empathize'],
                    ['A good business idea solves a real problem for real customers.', $tf, 'True'],
                    ['Which stage of design thinking builds a quick, cheap model of the idea?', ['Prototype', 'Empathize', 'Define', 'Ideate'], 'Prototype'],
                    ['A "pain point" is a problem customers feel.', $tf, 'True'],
                    ['Ideate means…', ['Generating many possible solutions', 'Selling the product', 'Paying taxes', 'Hiring staff'], 'Generating many possible solutions'],
                ]],
                ['Quiz 3: The Business Model Canvas', 6, 'quiz', [
                    ['How many building blocks does the Business Model Canvas have?', ['Nine', 'Five', 'Seven', 'Twelve'], 'Nine'],
                    ['The value proposition explains why customers should choose your product.', $tf, 'True'],
                    ['Who developed the Business Model Canvas?', ['Alexander Osterwalder', 'Steve Jobs', 'Peter Drucker', 'Eric Ries'], 'Alexander Osterwalder'],
                    ['"Revenue streams" describes how the business earns money.', $tf, 'True'],
                    ['The groups of people a business serves are its…', ['Customer segments', 'Key partners', 'Cost structure', 'Channels'], 'Customer segments'],
                ]],
                ['Quiz 4: Lean Startup and the MVP', 7, 'quiz', [
                    ['MVP stands for…', ['Minimum viable product', 'Most valuable player', 'Maximum value price', 'Market verified plan'], 'Minimum viable product'],
                    ['The Lean Startup method was popularized by Eric Ries.', $tf, 'True'],
                    ['The lean startup loop is…', ['Build, measure, learn', 'Plan, wait, launch', 'Borrow, spend, repeat', 'Hire, fire, rehire'], 'Build, measure, learn'],
                    ['A pivot is a change in strategy based on what you learned.', $tf, 'True'],
                    ['Why build an MVP?', ['To test the idea with real users quickly and cheaply', 'To spend the whole budget at once', 'To avoid customers', 'To finish the product before testing'], 'To test the idea with real users quickly and cheaply'],
                ]],
                ['Midterm Examination', Course::MIDTERM_EXAM_WEEK, 'exam', [
                    ['A technopreneur uses technology to create value and a business.', $tf, 'True'],
                    ['Which is the correct order of design thinking?', ['Empathize, define, ideate, prototype, test', 'Test, prototype, define, ideate, empathize', 'Ideate, test, empathize, define, prototype', 'Define, test, ideate, empathize, prototype'], 'Empathize, define, ideate, prototype, test'],
                    ['The Business Model Canvas block for "how we reach customers" is…', ['Channels', 'Key resources', 'Revenue streams', 'Key activities'], 'Channels'],
                    ['An MVP must have every feature before it is shown to users.', $tf, 'False'],
                    ['Market research that you collect yourself, like surveys, is…', ['Primary research', 'Secondary research', 'Guesswork', 'Accounting'], 'Primary research'],
                    ['TAM stands for…', ['Total addressable market', 'Top annual margin', 'Target average money', 'Technology and management'], 'Total addressable market'],
                    ['A value proposition should be clear and focused on the customer.', $tf, 'True'],
                    ['A customer interview is mainly for…', ['Learning about the customer\'s problem', 'Selling right away', 'Collecting payments', 'Hiring the customer'], 'Learning about the customer\'s problem'],
                    ['Competitor analysis helps you find a gap in the market.', $tf, 'True'],
                    ['Which is a key partner for a food delivery app?', ['Partner restaurants', 'The app\'s logo', 'Customer complaints', 'Office chairs'], 'Partner restaurants'],
                ]],
                ['Quiz 5: Costs, Pricing and Break-even', 11, 'quiz', [
                    ['Rent that stays the same every month is a…', ['Fixed cost', 'Variable cost', 'Revenue', 'Profit'], 'Fixed cost'],
                    ['Variable costs change with the number of units made.', $tf, 'True'],
                    ['Break-even units = fixed costs ÷ (price − …)', ['Variable cost per unit', 'Fixed cost', 'Total revenue', 'Tax'], 'Variable cost per unit'],
                    ['Fixed costs of 10,000, price 150 and variable cost 50 per unit give a break-even of 100 units.', $tf, 'True'],
                    ['Setting a price by adding a percentage to the cost is…', ['Cost-plus pricing', 'Free pricing', 'Random pricing', 'Barter'], 'Cost-plus pricing'],
                ]],
                ['Quiz 6: Funding a Startup', 13, 'quiz', [
                    ['Starting a business using your own savings is…', ['Bootstrapping', 'Venture capital', 'An IPO', 'A merger'], 'Bootstrapping'],
                    ['Angel investors are individuals who invest in early startups.', $tf, 'True'],
                    ['Raising small amounts from many people online is…', ['Crowdfunding', 'Bootstrapping', 'Bank loan', 'Franchising'], 'Crowdfunding'],
                    ['Venture capitalists usually ask for equity in the company.', $tf, 'True'],
                    ['A short, persuasive presentation to investors is a…', ['Pitch', 'Receipt', 'Memo', 'Permit'], 'Pitch'],
                ]],
                ['Quiz 7: Protecting and Registering the Business', 15, 'quiz', [
                    ['A sole proprietorship in the Philippines registers its business name with the…', ['DTI', 'SEC', 'DepEd', 'LTO'], 'DTI'],
                    ['Corporations and partnerships register with the SEC.', $tf, 'True'],
                    ['The government office for patents and trademarks is…', ['IPOPHL', 'PAGASA', 'PhilHealth', 'LTFRB'], 'IPOPHL'],
                    ['A business needs to register with the BIR for taxes.', $tf, 'True'],
                    ['A new app\'s name and logo are best protected by a…', ['Trademark', 'Patent', 'Barangay clearance', 'Receipt'], 'Trademark'],
                ]],
                ['Final Examination', Course::FINAL_EXAM_WEEK, 'exam', [
                    ['Profit = revenue − total costs.', $tf, 'True'],
                    ['With fixed costs of 20,000, price 100 and variable cost 60, break-even is…', ['500 units', '200 units', '333 units', '1,000 units'], '500 units'],
                    ['Which funding gives away part of the company?', ['Equity investment', 'Bootstrapping', 'Personal savings', 'Pre-orders'], 'Equity investment'],
                    ['A pitch deck usually includes the problem, the solution and the market.', $tf, 'True'],
                    ['Which agency registers a corporation in the Philippines?', ['SEC', 'DTI', 'BIR', 'LGU only'], 'SEC'],
                    ['Patents protect…', ['Inventions', 'Brand names', 'Songs', 'Business permits'], 'Inventions'],
                    ['Customer feedback after launch should be ignored.', $tf, 'False'],
                    ['Scaling a startup means…', ['Growing it to serve many more customers', 'Closing it', 'Selling the office', 'Reducing customers'], 'Growing it to serve many more customers'],
                    ['The Innovative Startup Act is RA 11337.', $tf, 'True'],
                    ['An exit strategy describes…', ['How founders and investors may leave or cash out', 'The office fire exit', 'Firing employees', 'Product returns'], 'How founders and investors may leave or cash out'],
                ]],
            ],
            'activities' => [
                ['Assignment 1: Profile of a Filipino Technopreneur', 2, 'assignment', 'Write a one-page profile of a Filipino tech founder: the problem, the product and one lesson for students.', [
                    'The founder started a delivery app after seeing how hard it was to order food in the province.', 'The first version only took orders by chat and was managed by hand.', 'Early customers were students and office workers near the campus.', 'The app grew by partnering with small local restaurants.', 'The founder failed twice before this business worked.', 'The lesson for me: start small and listen to customers.']],
                ['Performance Task: Problem Interviews', 4, 'performance_task', 'Interview five possible customers about a problem you want to solve. Summarize what you learned.', [
                    'I interviewed five tricycle drivers about getting passengers.', 'Four said they wait for a long time at the terminal.', 'Most use a basic phone but a few have smartphones.', 'They said a booking app must be simple and cheap.', 'The real problem is uneven demand during the day.', 'I will change my idea to a simple text booking service.']],
                ['Assignment 2: Business Model Canvas', 6, 'assignment', 'Fill in all nine blocks of the Business Model Canvas for your team\'s idea.', [
                    'Customer segments: senior high and college students near the campus.', 'Value proposition: affordable printing that is ready when you arrive.', 'Channels: a simple web form and the class group chats.', 'Revenue streams: per-page printing fees and binding services.', 'Key partners: a nearby printing shop and a paper supplier.', 'Cost structure: printer ink, paper, rent and Internet.']],
                ['Project: MVP Prototype', 7, 'project', 'Build a minimum viable product (a mock-up, landing page or manual service) and test it with three users.', [
                    'Our MVP is a one-page website where students upload files to print.', 'We did the printing by hand to test demand before building more.', 'Three classmates used it and paid for their prints.', 'They asked for a way to know when the print is ready.', 'We added a text message when the order is done.', 'The test showed people will pay for convenience.']],
                ['Case Study: Costing and Pricing a Product', 11, 'project', 'Compute the fixed costs, variable costs, price and break-even point for your product. Show your solution.', [
                    'Our fixed costs are 12,000 pesos per month for rent and Internet.', 'The variable cost of one order is 35 pesos.', 'We set the price at 75 pesos using cost-plus pricing.', 'Break-even is 12,000 divided by 40, which is 300 orders a month.', 'That is about 14 orders per school day.', 'We think this is reachable after two months of promotion.']],
                ['Performance Task: Funding Plan', 13, 'performance_task', 'Explain how your team will fund the first year: savings, grants, investors or crowdfunding. Give amounts.', [
                    'We will start by bootstrapping with 15,000 pesos from our savings.', 'We will join a university startup competition for seed funding.', 'We will apply for a government startup grant after we have users.', 'We do not want investors yet because we want to test the idea first.', 'Pre-orders from customers will help pay for supplies.', 'Our goal is to reach break-even in six months.']],
                ['Group Presentation: Pitch Deck', 15, 'project', 'Prepare a ten-slide pitch: problem, solution, market, business model, competition, team, financials and the ask.', [
                    'The problem: students waste time lining up at printing shops.', 'Our solution lets them send files ahead and pick up their prints.', 'Our market is the 6,000 students on campus.', 'We earn from printing fees and a small convenience fee.', 'Our team has a developer, a designer and a business lead.', 'We are asking for 50,000 pesos to buy a second printer.']],
                ['Final Project: Startup Business Plan', 17, 'project', 'Submit your complete startup plan with the canvas, MVP results, costing, funding and registration steps.', [
                    'Our startup is a campus printing and pick-up service.', 'We tested the MVP with thirty students over two weeks.', 'We will register the business name with the DTI.', 'We will get a barangay clearance, a mayor\'s permit and register with the BIR.', 'Our name and logo will be filed as a trademark with IPOPHL.', 'Next semester we plan to add online payment.']],
                ['Reflection Paper: Becoming a Technopreneur', 17, 'project', 'Write 500 words on what you learned about yourself as a possible technopreneur.', [
                    'I used to think a business needs a lot of money to start.', 'I learned that talking to customers is the most important first step.', 'Failing early with a cheap MVP is better than failing late.', 'Working with a team taught me to divide tasks and trust others.', 'I am more confident that I can build something useful.', 'I want to start a small tech service after graduation.']],
            ],
            'project_title' => 'Final Project: Startup Business Plan',
            'live' => [[2, 'Online lecture: What is technopreneurship?', 'meet'], [5, 'Consultation: Problem interviews', 'zoom'], [8, 'Midterm exam review', 'meet'],
                [12, 'Guest talk: A local startup founder', 'zoom'], [16, 'Pitch rehearsal', 'meet'], [17, 'Final exam review', 'zoom']],
            'announcements' => [
                [1, 0, 'Welcome to ITPC 113: Technopreneurship!', "Welcome! This semester you will turn a real problem into a startup idea and test it with real people.\n\nGrading: Midterm 40%, Final term 60%.\n\nForm teams of four or five by Week 3. Your team works on one idea all semester.", 'normal', true],
                [3, 2, 'Teams and ideas due Friday', 'Post your team members and your problem statement on the course board by Friday.', 'normal', false],
                [8, 3, 'Midterm examination next week (Week 9)', "The midterm covers technopreneurship, design thinking, the Business Model Canvas, lean startup and market research.\n\nBring a calculator, a pen and your school ID.", 'important', false],
                [12, 1, 'Guest talk on Thursday', 'A local startup founder will join our online class on Thursday at 7:00 PM. Prepare one question per team.', 'normal', false],
                [17, 3, 'Pitch day and final examination', 'Team pitches are on Monday; the final exam is on Thursday. Submit your startup plan before the pitch.', 'important', false],
                [18, 6, 'Final grades are being computed', 'Great pitches, everyone! Check your grades in the Grades tab.', 'normal', false],
            ],
            'prep' => [[3, 'Invite a local founder for the guest talk', 3, 'Done', 'Confirmed for Week 12.'], [11, 'Prepare the costing worksheet template', 0, 'Done', 'Shared on the course page.']],
            'projects' => [
                ['Agila', 'PrintGo campus printing', 'Send files ahead and pick up prints without lining up.'],
                ['Narra', 'TrikeText booking', 'Book a tricycle by text message from your barangay.'],
                ['Tarsier', 'Ani Market', 'Farmers post harvest prices; buyers reserve produce.'],
                ['Sampaguita', 'Bayad Split', 'Split and track shared expenses among boarders.'],
                ['Kalamansi', 'Tutor Tap', 'Book a peer tutor by subject and time.'],
                ['Mangga', 'RepairNow', 'Find and book phone and laptop repair near campus.'],
                ['Pili', 'Ukay Online', 'Sell pre-loved clothes with pickup on campus.'],
                ['Durian', 'Baon Box', 'Pre-order affordable home-cooked lunches.'],
            ],
        ];
    }
}
