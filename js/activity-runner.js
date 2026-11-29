/**
 * Activity page bootstrap — uses engine registry or legacy multi-question mode
 */
(function () {
    const cfg = window.ACTIVITY_CONFIG || {};
    const engine = (cfg.activityData && cfg.activityData.engine) || cfg.activityType;

    document.addEventListener('DOMContentLoaded', function () {
        const usedEngine = runActivity(cfg);

        if (usedEngine) {
            window.playInstruction = function () {
                if (cfg.audioInstruction && typeof playAudio === 'function') {
                    playAudio(cfg.audioInstruction);
                }
            };
            if (cfg.audioInstruction) {
                setTimeout(() => playInstruction(), 400);
            }
            return;
        }

        initLegacyQuiz(cfg);
    });

    function saveInteractiveProgress() {
        fetch(cfg.saveProgressUrl || '../api/save-progress.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrfToken || '' },
            credentials: 'same-origin',
            body: JSON.stringify({
                activity_id: cfg.activityId,
                score: 100,
                completed: 1,
                stars: 3
            })
        }).catch(function () {});
    }

    function initLegacyQuiz(cfg) {
        let currentQuestion = 0;
        let score = 0;
        const fallbackEngine = (cfg.activityData && cfg.activityData.engine) || cfg.engine || '';
        const totalQuestions = ['song', 'game', 'number_identification', 'number_sequencing', 'missing_numbers'].includes(fallbackEngine)
            || ['song', 'game'].includes(cfg.activityType) ? 1 : (cfg.totalQuestions || 5);
        let correctAnswer = 0;
        const activityData = cfg.activityData || {};
        const activityType = cfg.activityType;

        const status = document.getElementById('legacyQuizStatus');
        const totalEl = document.getElementById('totalQuestions');
        if (status) status.style.display = 'flex';
        if (totalEl) totalEl.textContent = totalQuestions;

        window.playInstruction = function () {
            if (cfg.audioInstruction) playAudio(cfg.audioInstruction);
        };

        window.goBack = function () {
            window.location.href = 'activities?module_id=' + cfg.moduleId + '&lang=' + (cfg.lang || 'en');
        };

        loadQuestion();
        playInstruction();

        function loadQuestion() {
            const display = document.getElementById('activityDisplay');
            const options = document.getElementById('answerOptions');
            display.innerHTML = '';
            options.innerHTML = '';

            if (fallbackEngine === 'number_identification') loadNumberRecognition(display, options);
            else if (fallbackEngine === 'number_sequencing') loadNumberSequence(display, options);
            else if (fallbackEngine === 'missing_numbers') loadMissingNumber(display, options);
            else if (fallbackEngine === 'legacy_shapes') loadLegacyShapes(display, options);
            else if (fallbackEngine === 'legacy_spatial') loadSpatial(display, options);
            else if (activityType === 'counting') loadCounting(display, options);
            else if (activityType === 'shapes') loadShapes(display, options);
            else if (activityType === 'addition') loadAddition(display, options);
            else if (activityType === 'subtraction') loadSubtraction(display, options);
            else if (activityType === 'matching') loadMatching(display, options);
            else if (activityType === 'game') loadGame(display, options);
            else if (activityType === 'song') loadSong(display, options);
            else if (activityType === 'quiz') loadQuiz(display, options);
            else loadQuiz(display, options);
        }

        function loadNumberRecognition(display, options) {
            const min = Number(activityData.min ?? 1); const max = Number(activityData.max ?? 10);
            correctAnswer = Math.floor(Math.random() * (max - min + 1)) + min;
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'Find this number') + '</div>' +
                '<div class="legacy-target-number" aria-label="Target number">' + correctAnswer + '</div>';
            renderNumberChoices(options, correctAnswer, min, max);
        }

        function loadNumberSequence(display, options) {
            const min = Number(activityData.min ?? 1); const start = Math.min(min + Math.floor(Math.random() * 5), 17);
            correctAnswer = start + 3;
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'What number comes next?') + '</div>' +
                '<div class="legacy-sequence">' + [start, start + 1, start + 2, '?'].map(function (n) { return '<span>' + n + '</span>'; }).join('') + '</div>';
            renderNumberChoices(options, correctAnswer, Math.max(0, start), start + 5);
        }

        function loadMissingNumber(display, options) {
            const min = Number(activityData.min ?? 1); const start = Math.min(min + Math.floor(Math.random() * 5), 17);
            correctAnswer = start + 2;
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'Find the missing number') + '</div>' +
                '<div class="legacy-sequence"><span>' + start + '</span><span>' + (start + 1) + '</span><span>?</span><span>' + (start + 3) + '</span></div>';
            renderNumberChoices(options, correctAnswer, Math.max(0, start), start + 5);
        }

        function loadLegacyShapes(display, options) {
            const name = String(cfg.activityName || '').toLowerCase();
            const target = String(activityData.shape || (name.includes('square') ? 'square' : 'circle')).toLowerCase();
            const shapes = ['circle', 'square', 'triangle', 'rectangle'];
            const icons = { circle: '●', square: '■', triangle: '▲', rectangle: '▰' };
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || ('Find the ' + target)) + '</div>';
            shapes.forEach(function (shape) {
                const button = document.createElement('button'); button.type = 'button'; button.className = 'answer-btn legacy-shape-choice';
                button.innerHTML = '<span aria-hidden="true">' + icons[shape] + '</span><span>' + shape.charAt(0).toUpperCase() + shape.slice(1) + '</span>';
                button.addEventListener('click', function () {
                    if (shape === target) { button.classList.add('correct'); score++; updateScore(); setTimeout(nextQuestion, 500); }
                    else { button.classList.add('incorrect'); showErrorFeedback(); }
                });
                options.appendChild(button);
            });
        }

        function loadSpatial(display, options) {
            const choices = [
                { label: 'Above', correct: true },
                { label: 'Below', correct: false },
                { label: 'Beside', correct: false }
            ];
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'Where is the star?') + '</div>' +
                '<div class="legacy-spatial-scene"><span class="legacy-spatial-star">★</span><span class="legacy-spatial-box">▣</span></div>';
            choices.forEach(function (choice) {
                const button = document.createElement('button'); button.type = 'button'; button.className = 'answer-btn'; button.textContent = choice.label;
                button.addEventListener('click', function () {
                    if (choice.correct) { button.classList.add('correct'); score++; updateScore(); setTimeout(nextQuestion, 500); }
                    else { button.classList.add('incorrect'); showErrorFeedback(); }
                });
                options.appendChild(button);
            });
        }

        function renderNumberChoices(options, correct, min, max) {
            const choices = [correct]; let tries = 0;
            while (choices.length < 3 && tries++ < 40) {
                const value = Math.floor(Math.random() * (max - min + 1)) + min;
                if (!choices.includes(value)) choices.push(value);
            }
            choices.sort(() => Math.random() - 0.5).forEach(function (value) {
                const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'answer-btn'; btn.textContent = value;
                btn.addEventListener('click', function () { validateAnswer(value, correct, btn); }); options.appendChild(btn);
            });
        }

        function loadMatching(display, options) {
            const concept = String(activityData.concept || activityData.sort_by || 'number').toLowerCase();
            let prompt = cfg.audioInstruction || cfg.activityDescription || 'Choose the matching answer.';
            let choices;
            let answer;
            if (concept.includes('size')) {
                prompt = 'Which one is bigger?'; choices = ['🐜 Small', '🐘 Big', '🐈 Medium']; answer = '🐘 Big';
            } else if (concept.includes('height')) {
                prompt = 'Which one is taller?'; choices = ['🌱 Short', '🌳 Tall', '🌿 Medium']; answer = '🌳 Tall';
            } else if (concept.includes('weight')) {
                prompt = 'Which one is heavier?'; choices = ['🪶 Light', '🪨 Heavy', '📦 Medium']; answer = '🪨 Heavy';
            } else if (concept.includes('time') || concept.includes('day') || concept.includes('routine')) {
                if (concept.includes('routine')) {
                    prompt = cfg.audioInstruction || 'What do you do first in the morning?';
                    choices = ['🌅 Wake up', '🍽️ Eat lunch', '🌙 Go to sleep']; answer = '🌅 Wake up';
                } else {
                    prompt = cfg.audioInstruction || 'Choose the correct time of day.';
                    choices = ['🌞 Day', '🌙 Night', '🌆 Evening']; answer = concept.includes('night') ? '🌙 Night' : '🌞 Day';
                }
            } else if (concept.includes('coin') || concept.includes('value')) {
                prompt = cfg.audioInstruction || 'Choose the coin with the greater value.';
                choices = ['🪙 100', '🪙 500', '🪙 200']; answer = '🪙 500';
            } else if (concept.includes('spatial')) {
                prompt = cfg.audioInstruction || 'Where is the star?';
                choices = ['⬆️ Above', '⬇️ Below', '➡️ Beside']; answer = '⬆️ Above';
            } else if (concept.includes('color')) {
                prompt = cfg.audioInstruction || 'Choose the objects with the same color.';
                choices = ['🔴 Red', '🔵 Blue', '🟢 Green']; answer = '🔴 Red';
            } else if (concept.includes('category')) {
                prompt = cfg.audioInstruction || 'Choose the group that belongs together.';
                choices = ['🍎 🍊 🍌 Fruit', '🐶 📘 🚗 Mixed', '⭐ 🥄 🐟 Mixed']; answer = '🍎 🍊 🍌 Fruit';
            } else {
                prompt = cfg.audioInstruction || 'Find the matching group.';
                choices = ['🍎 🍎', '⭐ ⭐ ⭐', '🍊']; answer = '🍎 🍎';
            }
            display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(prompt) + '</div>';
            renderTextChoices(options, choices, answer);
        }

        function loadGame(display, options) {
            const gameName = String(activityData.game || '').toLowerCase();
            if (gameName.includes('memory')) {
                const faces = ['1', '2', '3', '1', '2', '3'].sort(() => Math.random() - 0.5);
                let first = null;
                let locked = false;
                let pairs = 0;
                display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'Find the matching pairs!') + '</div>' +
                    '<div class="legacy-memory-grid" role="group" aria-label="Memory matching game"></div>';
                const board = display.querySelector('.legacy-memory-grid');
                faces.forEach(function (face) {
                    const card = document.createElement('button'); card.type = 'button'; card.className = 'legacy-memory-card';
                    card.textContent = '?'; card.setAttribute('aria-label', 'Hidden card');
                    card.addEventListener('click', function () {
                        if (locked || card.classList.contains('matched') || card === first) return;
                        card.textContent = face; card.setAttribute('aria-label', 'Number ' + face);
                        if (!first) { first = card; return; }
                        if (first.textContent === card.textContent) {
                            first.classList.add('matched'); card.classList.add('matched'); first = null; pairs++;
                            if (pairs === 3) { score++; updateScore(); setTimeout(nextQuestion, 500); }
                        } else {
                            locked = true;
                            setTimeout(function () {
                                card.textContent = '?'; first.textContent = '?';
                                card.setAttribute('aria-label', 'Hidden card'); first.setAttribute('aria-label', 'Hidden card');
                                first = null; locked = false;
                            }, 700);
                        }
                    });
                    board.appendChild(card);
                });
                options.innerHTML = '';
                return;
            }
            if (gameName.includes('puzzle')) {
                const missing = Math.floor(Math.random() * 9) + 1;
                display.innerHTML = '<div class="legacy-activity-prompt">' + escapeHtml(cfg.audioInstruction || 'Complete the number puzzle') + '</div>' +
                    '<div class="legacy-game-board">' + Array.from({ length: 9 }, (_, i) => '<span>' + (i + 1 === missing ? '?' : i + 1) + '</span>').join('') + '</div>';
                renderNumberChoices(options, missing, 1, 9);
                return;
            }
            const target = Math.floor(Math.random() * 9) + 1;
            const prompt = cfg.audioInstruction || 'Find the number ' + target + '!';
            display.innerHTML = '<div class="legacy-game-board" aria-label="Number game">' +
                Array.from({ length: 9 }, (_, i) => '<span>' + (i + 1) + '</span>').join('') + '</div>';
            options.innerHTML = '<p class="activity-prompt">' + escapeHtml(prompt) + '</p>';
            const distractorA = target < 9 ? target + 1 : target - 1;
            const distractorB = target > 2 ? target - 2 : target + 2;
            [target, distractorA, distractorB].sort(() => Math.random() - 0.5).forEach(function (value) {
                    const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'answer-btn'; btn.textContent = value;
                    btn.addEventListener('click', function () { validateAnswer(value, target, btn); }); options.appendChild(btn);
                });
        }

        function loadSong(display, options) {
            const isSwahili = (cfg.lang || 'en') === 'sw';
            const lyric = isSwahili ? 'Moja, mbili, tatu, nne, tano…' : 'One, two, three, four, five…';
            display.innerHTML = '<div class="legacy-song-card"><div class="legacy-song-icon" aria-hidden="true">🎵</div>' +
                '<h2>' + escapeHtml(cfg.activityName || (isSwahili ? 'Wimbo wa kuhesabu' : 'Counting song')) + '</h2>' +
                '<p>' + escapeHtml(lyric) + '</p><div class="legacy-song-numbers">1&nbsp; 2&nbsp; 3&nbsp; 4&nbsp; 5</div></div>';
            const listen = document.createElement('button'); listen.type = 'button'; listen.className = 'answer-btn';
            listen.textContent = isSwahili ? '🔊 Sikiliza tena' : '🔊 Listen again';
            listen.addEventListener('click', function () { if (typeof playAudio === 'function') playAudio((cfg.audioInstruction || lyric) + ' ' + lyric); });
            const done = document.createElement('button'); done.type = 'button'; done.className = 'answer-btn';
            done.textContent = isSwahili ? 'Nimeimba!' : 'I sang it!'; done.addEventListener('click', nextQuestion);
            options.append(listen, done);
            // Avoid speech overlap: the Listen button plays the lyric on demand.
        }

        function loadQuiz(display, options) {
            const quiz = String(activityData.quiz || '').toLowerCase();
            if (quiz.includes('shape')) return loadLegacyShapes(display, options);
            if (quiz.includes('comprehensive') && currentQuestion % 2 === 1) return loadLegacyShapes(display, options);
            loadCounting(display, options);
        }

        function renderTextChoices(container, choices, correct) {
            choices.forEach(function (choice) {
                const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'answer-btn'; btn.textContent = choice;
                btn.addEventListener('click', function () {
                    if (choice === correct) { btn.classList.add('correct'); score++; updateScore(); setTimeout(nextQuestion, 500); }
                    else { btn.classList.add('incorrect'); showErrorFeedback(); }
                });
                container.appendChild(btn);
            });
        }

        function updateScore() {
            const scoreEl = document.getElementById('scoreDisplay'); if (scoreEl) scoreEl.textContent = score;
        }

        function escapeHtml(value) {
            return String(value || '').replace(/[&<>"']/g, function (ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function loadCounting(display, options) {
            const min = activityData.min || 1;
            const max = activityData.max || 10;
            const object = activityData.object || 'apple';
            correctAnswer = Math.floor(Math.random() * (max - min + 1)) + min;
            const container = document.createElement('div');
            container.className = 'activity-objects';
            const emoji = ActivityCore.OBJECT_EMOJIS[object] || '🍎';
            for (let i = 0; i < correctAnswer; i++) {
                const obj = document.createElement('span');
                obj.className = 'activity-object';
                obj.textContent = emoji;
                container.appendChild(obj);
            }
            display.appendChild(container);
            generateAnswerOptions(options, correctAnswer, min, max);
        }

        function loadShapes(display, options) {
            const shape = activityData.shape || 'circle';
            const shapes = ['circle', 'square', 'triangle', 'star'];
            const icons = { circle: '⭕', square: '⬜', triangle: '🔺', star: '⭐' };
            correctAnswer = shapes.indexOf(shape);
            const container = document.createElement('div');
            container.className = 'activity-objects';
            shapes.forEach((s, index) => {
                const div = document.createElement('div');
                div.className = 'activity-object';
                div.style.fontSize = '5rem';
                div.style.cursor = 'pointer';
                div.textContent = icons[s];
                div.onclick = function () { validateShape(index, div); };
                container.appendChild(div);
            });
            display.appendChild(container);
            options.innerHTML = '<p class="text-center activity-prompt">Click on the correct shape!</p>';
        }

        function loadAddition(display, options) {
            const min = activityData.min || 1;
            const max = activityData.max || 5;
            const n1 = Math.floor(Math.random() * (max - min + 1)) + min;
            const n2 = Math.floor(Math.random() * (max - min + 1)) + min;
            correctAnswer = n1 + n2;
            display.innerHTML = '<div style="font-size:4rem;font-weight:700;color:var(--primary-blue)">' + n1 + ' + ' + n2 + ' = ?</div>';
            generateAnswerOptions(options, correctAnswer, min, max * 2);
        }

        function loadSubtraction(display, options) {
            const min = activityData.min || 1;
            const max = activityData.max || 5;
            const n1 = Math.floor(Math.random() * (max - min + 1)) + min;
            const n2 = Math.floor(Math.random() * n1) + 1;
            correctAnswer = n1 - n2;
            display.innerHTML = '<div style="font-size:4rem;font-weight:700;color:var(--primary-blue)">' + n1 + ' - ' + n2 + ' = ?</div>';
            generateAnswerOptions(options, correctAnswer, 0, max);
        }

        function generateAnswerOptions(options, correct, min, max) {
            const answers = [correct];
            while (answers.length < 3) {
                const w = Math.floor(Math.random() * (max - min + 1)) + min;
                if (!answers.includes(w) && w >= 0) answers.push(w);
            }
            ActivityCore.shuffle(answers).forEach((answer) => {
                const btn = document.createElement('button');
                btn.className = 'answer-btn';
                btn.textContent = answer;
                btn.onclick = function () { validateAnswer(answer, correct, btn); };
                options.appendChild(btn);
            });
        }

        function validateShape(index, el) {
            if (index === correctAnswer) {
                el.style.transform = 'scale(1.3)';
                showStarAnimation();
                score++;
                updateScore();
                setTimeout(nextQuestion, 1500);
            } else {
                showErrorFeedback();
            }
        }

        function validateAnswer(selected, correct, button) {
            if (selected === correct) {
                button.classList.add('correct');
                showStarAnimation();
                score++;
                updateScore();
                setTimeout(nextQuestion, 1500);
            } else {
                button.classList.add('incorrect');
                showErrorFeedback();
                setTimeout(() => button.classList.remove('incorrect'), 500);
            }
        }

        function nextQuestion() {
            currentQuestion++;
            const pct = (currentQuestion / totalQuestions) * 100;
            const bar = document.getElementById('progressBar');
            if (bar) { bar.style.width = pct + '%'; bar.textContent = Math.round(pct) + '%'; }
            const currentEl = document.getElementById('currentQuestion'); if (currentEl) currentEl.textContent = Math.min(currentQuestion + 1, totalQuestions);
            if (currentQuestion >= totalQuestions) showCompletion();
            else {
                document.getElementById('nextActivityBar').style.display = 'flex';
                document.getElementById('nextActivityBtn').onclick = function () {
                    document.getElementById('nextActivityBar').style.display = 'none';
                    loadQuestion();
                };
            }
        }

        function saveProgressToServer(completed) {
            const cfg = window.ACTIVITY_CONFIG || {};
            if (!cfg.activityId) return;
            const pct = totalQuestions > 0 ? Math.round((score / totalQuestions) * 100) : 0;
            const stars = score >= totalQuestions ? 3 : (score >= totalQuestions * 0.6 ? 2 : 1);
            fetch(cfg.saveProgressUrl || '../api/save-progress.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrfToken || '' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    activity_id: cfg.activityId,
                    score: pct,
                    completed: completed ? 1 : 0,
                    stars: stars
                })
            }).catch(function () {});
        }

        function showCompletion() {
            saveProgressToServer(true);
            document.getElementById('activityDisplay').innerHTML =
                '<div style="text-align:center"><i class="fas fa-trophy" style="font-size:6rem;color:var(--primary-yellow)"></i>' +
                '<h2>Great Job!</h2><p>You scored ' + score + ' / ' + totalQuestions + '</p></div>';
            document.getElementById('answerOptions').innerHTML = '';
            document.getElementById('nextActivityBar').style.display = 'flex';
            document.getElementById('nextActivityBtn').innerHTML = '<i class="fas fa-redo me-2"></i>Try Again';
            document.getElementById('nextActivityBtn').onclick = function () { location.reload(); };
            playAudio('Congratulations! You completed the activity!');
        }
    }
})();
