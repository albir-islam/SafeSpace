<?php
require_once '../config/config.php';

ss_require_kids_mode();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Stories | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .card { background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 16px; padding: 16px; box-shadow: var(--shadow-sm); max-width: 980px; width: 100%; margin: 0 auto; }

        .kids-story-list { display: grid; gap: 12px; }

        .kids-story-pill {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 14px 14px 18px;
            border-radius: 999px;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            color: var(--text-primary);
            box-shadow: var(--shadow-md);
            cursor: pointer;
            text-align: left;
        }

        .kids-story-pill:hover { box-shadow: var(--shadow-lg); }

        .kids-story-title { font-weight: 800; letter-spacing: .2px; color: var(--text-primary); }
        .kids-story-meta { font-size: 13px; color: var(--text-muted); margin-top: 2px; }

        .kids-story-play {
            flex: 0 0 auto;
            width: 44px;
            height: 44px;
            border-radius: 999px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(57, 255, 20, 0.26);
            background: rgba(57, 255, 20, 0.12);
            color: var(--accent-primary);
            box-shadow: var(--shadow-sm);
        }

        .kids-story-modal { position: fixed; inset: 0; display: none; z-index: 9999; }
        .kids-story-modal.is-open { display: block; }
        .kids-story-modal__backdrop { position: absolute; inset: 0; background: rgba(0, 0, 0, 0.55); }

        .kids-story-modal__panel {
            position: relative;
            max-width: 980px;
            margin: 60px auto;
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 18px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }

        .kids-story-modal__header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-soft);
            background: var(--bg-soft);
        }

        .kids-story-modal__title { margin: 0; font-size: 16px; color: var(--text-primary); }

        .kids-story-close {
            border: 1px solid rgba(57, 255, 20, 0.24);
            background: linear-gradient(180deg, rgba(57, 255, 20, 0.18), rgba(16, 27, 21, 0.92));
            color: var(--text-primary);
            padding: 8px 12px;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: var(--shadow-sm);
        }

        .kids-story-stage { position: relative; padding: 16px; }

        .kids-story-stage__img {
            width: 100%;
            max-height: 420px;
            object-fit: contain;
            border-radius: 16px;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            box-shadow: var(--shadow-md);
        }

        .kids-story-bubble {
            position: absolute;
            left: 18px;
            right: 18px;
            bottom: 18px;
            display: flex;
            justify-content: flex-start;
            pointer-events: none;
        }

        .kids-story-bubble__inner {
            max-width: min(680px, 92%);
            border-radius: 16px;
            border: 1px solid var(--border-soft);
            background: rgba(16, 27, 21, 0.92);
            box-shadow: var(--shadow-lg);
            padding: 12px 14px;
        }

        .kids-story-bubble__inner.is-right { margin-left: auto; background: rgba(57, 255, 20, 0.12); }

        .kids-story-speaker {
            font-weight: 800;
            font-size: 12px;
            letter-spacing: .25px;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .kids-story-subtitle { color: var(--text-primary); line-height: 1.4; }

        .kids-story-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px 16px;
        }

        .kids-story-btn {
            border: 1px solid rgba(57, 255, 20, 0.24);
            background: linear-gradient(180deg, rgba(57, 255, 20, 0.16), rgba(16, 27, 21, 0.92));
            color: var(--text-primary);
            padding: 10px 12px;
            border-radius: 14px;
            cursor: pointer;
            box-shadow: var(--shadow-sm);
        }

        .kids-story-status { font-size: 12px; color: var(--text-muted); }

        /* Comic-style Story Styles */
        .comic-story-stage {
            position: relative;
            min-height: 600px;
            background:
                radial-gradient(900px 320px at 18% 18%, rgba(57, 255, 20, 0.08), rgba(57, 255, 20, 0.0) 62%),
                radial-gradient(780px 340px at 84% 26%, rgba(240, 247, 244, 0.05), rgba(240, 247, 244, 0.0) 64%),
                linear-gradient(180deg, rgba(11, 24, 18, 0.96), rgba(7, 17, 13, 0.96));
            padding: 24px;
            display: flex;
            align-items: stretch;
            gap: 24px;
        }

        .comic-visual-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 16px;
            padding: 20px;
            border-radius: 16px;
            background: var(--bg-soft);
            border: 2px dashed rgba(57, 255, 20, 0.22);
            min-height: 400px;
        }

        .comic-visual-image {
            max-width: 100%;
            max-height: 350px;
            object-fit: contain;
            border-radius: 12px;
            opacity: 0;
            transform: scale(0.9);
            transition: all 0.5s ease;
        }

        .comic-visual-image.is-visible {
            opacity: 1;
            transform: scale(1);
        }

        .comic-upload-area {
            width: 100%;
            max-width: 400px;
            padding: 30px;
            border: 3px dashed rgba(57, 255, 20, 0.24);
            border-radius: 16px;
            background: rgba(16, 27, 21, 0.80);
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            opacity: 0;
            transform: translateY(20px);
        }

        .comic-upload-area.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        .comic-upload-area:hover {
            border-color: rgba(57, 255, 20, 0.55);
            background: rgba(16, 27, 21, 0.92);
        }

        .comic-upload-label {
            display: block;
            font-size: 18px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 8px;
        }

        .comic-upload-hint {
            font-size: 14px;
            color: var(--text-muted);
        }

        .comic-combined-images {
            display: flex;
            gap: 20px;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            opacity: 0;
            transform: translateY(20px);
        }

        .comic-combined-images.is-visible {
            opacity: 1;
            transform: translateY(0);
            animation: float 3s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }

        .comic-combined-images img {
            max-width: 250px;
            max-height: 250px;
            border-radius: 12px;
            border: 2px solid rgba(57, 255, 20, 0.18);
            box-shadow: var(--shadow-sm);
        }

        .comic-puppy-container {
            position: relative;
            flex: 0 0 280px;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
        }

        .comic-chat-bubble {
            position: absolute;
            bottom: 220px;
            left: 0;
            right: 0;
            padding: 0 20px;
            opacity: 0;
            transform: scale(0.8) translateY(20px);
            transition: all 0.3s ease;
            pointer-events: none;
        }

        .comic-chat-bubble.is-visible {
            opacity: 1;
            transform: scale(1) translateY(0);
        }

        .comic-bubble-inner {
            background: rgba(16, 27, 21, 0.92);
            border: 2px solid rgba(57, 255, 20, 0.28);
            border-radius: 20px;
            padding: 16px 20px;
            box-shadow: var(--shadow-md);
            position: relative;
            min-height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .comic-bubble-inner::after {
            content: '';
            position: absolute;
            bottom: -18px;
            right: 50px;
            width: 0;
            height: 0;
            border-left: 15px solid transparent;
            border-right: 15px solid transparent;
            border-top: 20px solid rgba(57, 255, 20, 0.28);
        }

        .comic-bubble-inner::before {
            content: '';
            position: absolute;
            bottom: -12px;
            right: 53px;
            width: 0;
            height: 0;
            border-left: 12px solid transparent;
            border-right: 12px solid transparent;
            border-top: 16px solid rgba(16, 27, 21, 0.92);
            z-index: 1;
        }

        .comic-bubble-text {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-primary);
            line-height: 1.5;
            text-align: center;
            font-family: 'Comic Sans MS', 'Chalkboard SE', cursive, sans-serif;
        }

        .comic-puppy-image {
            width: 200px;
            height: 200px;
            object-fit: contain;
            filter: drop-shadow(0 8px 24px rgba(0, 0, 0, 0.35));
        }

        .comic-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 16px;
            background: rgba(16, 27, 21, 0.72);
            border-top: 1px solid var(--border-soft);
        }

        @media (max-width: 768px) {
            .comic-story-stage {
                flex-direction: column;
                min-height: auto;
            }
            .comic-puppy-container {
                flex: 0 0 auto;
                min-height: 300px;
            }
            .comic-chat-bubble {
                bottom: 180px;
            }
        }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Stories</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Stories';
                    $kids_intro_subtitle = 'A quiet place for stories and gentle reading.';
                    $kids_intro_badges = ['📖 Coming soon', '🌿 Calm moments'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="card">
                    <div class="kids-story-list">
                        <button type="button" class="kids-story-pill" data-story-id="mental-health" aria-label="Play story: General Idea of Mental Health">
                            <div>
                                <div class="kids-story-title">General Idea of Mental Health</div>
                                <div class="kids-story-meta">Meet Puppy Tom and learn about your mind.</div>
                            </div>
                            <div class="kids-story-play" aria-hidden="true">▶</div>
                        </button>
                    </div>
                </div>

                <div id="kidsStoryModal" class="kids-story-modal" aria-hidden="true">
                    <div class="kids-story-modal__backdrop" data-kids-story-close="true"></div>
                    <div class="kids-story-modal__panel" role="dialog" aria-modal="true" aria-labelledby="kidsStoryModalTitle">
                        <div class="kids-story-modal__header">
                            <h3 id="kidsStoryModalTitle" class="kids-story-modal__title">Story</h3>
                            <button type="button" class="kids-story-close" data-kids-story-close="true">Close</button>
                        </div>

                        <div class="kids-story-stage">
                            <img id="kidsStoryImage" class="kids-story-stage__img" src="" alt="Story characters">
                            <div class="kids-story-bubble">
                                <div id="kidsStoryBubble" class="kids-story-bubble__inner">
                                    <div id="kidsStorySpeaker" class="kids-story-speaker" style="display:none;"></div>
                                    <div id="kidsStorySubtitle" class="kids-story-subtitle">Loading…</div>
                                </div>
                            </div>
                        </div>

                        <div class="kids-story-controls">
                            <div style="display:flex; gap:10px; align-items:center;">
                                <button type="button" id="kidsStoryToggle" class="kids-story-btn">Pause</button>
                                <button type="button" id="kidsStoryRestart" class="kids-story-btn">Restart</button>
                            </div>
                            <div id="kidsStoryStatus" class="kids-story-status"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(() => {
    const STORIES = {
        'mental-health': {
            title: 'General Idea of Mental Health',
            type: 'comic',
            puppyImageSrc: '../images/kids/dog.png',
            drawingImageSrc: '../images/kids/drawing_puppy.png',
            mindImageSrc: '../images/kids/mind_puppy.png',
        },
    };

    const modal = document.getElementById('kidsStoryModal');
    const titleEl = document.getElementById('kidsStoryModalTitle');
    const imageEl = document.getElementById('kidsStoryImage');
    const bubbleEl = document.getElementById('kidsStoryBubble');
    const speakerEl = document.getElementById('kidsStorySpeaker');
    const subtitleEl = document.getElementById('kidsStorySubtitle');
    const toggleBtn = document.getElementById('kidsStoryToggle');
    const restartBtn = document.getElementById('kidsStoryRestart');
    const statusEl = document.getElementById('kidsStoryStatus');

    let audio = null;
    let cues = [];
    let rafId = null;
    let activeCueIndex = -1;

    const setStatus = (msg) => { statusEl.textContent = msg || ''; };

    const openModal = () => {
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    const closeModal = () => {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        cleanupPlayback();
    };

    const cleanupPlayback = () => {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (audio) {
            audio.pause();
            audio.src = '';
            audio.load();
            audio = null;
        }
        cues = [];
        activeCueIndex = -1;
        speakerEl.style.display = 'none';
        subtitleEl.textContent = '';
        bubbleEl.classList.remove('is-right');
        toggleBtn.textContent = 'Pause';
        setStatus('');
    };

    const timeToSeconds = (timeStr) => {
        const m = timeStr.trim().match(/^(\d+):(\d+):(\d+)[,.](\d+)$/);
        if (!m) return 0;
        const hh = Number(m[1]);
        const mm = Number(m[2]);
        const ss = Number(m[3]);
        const ms = Number(m[4].padEnd(3, '0').slice(0, 3));
        return hh * 3600 + mm * 60 + ss + ms / 1000;
    };

    const parseSrt = (srtText) => {
        const blocks = srtText
            .replace(/\r/g, '')
            .split(/\n\s*\n/g)
            .map(b => b.trim())
            .filter(Boolean);

        const parsed = [];
        for (const block of blocks) {
            const lines = block.split('\n').map(l => l.trim()).filter(Boolean);
            if (lines.length < 2) continue;
            const timeLine = lines.find(l => l.includes('-->'));
            if (!timeLine) continue;
            const [startRaw, endRaw] = timeLine.split('-->').map(s => s.trim());
            const start = timeToSeconds(startRaw);
            const end = timeToSeconds(endRaw);
            const textLines = lines.filter(l => l !== timeLine && !/^\d+$/.test(l));
            const text = textLines.join('\n').trim();
            if (!text) continue;
            parsed.push({ start, end, text });
        }
        return parsed.sort((a, b) => a.start - b.start);
    };

    const splitSpeaker = (cueText) => {
        const t = cueText.replace(/\r/g, '').trim();
        const m = t.match(/^([A-Za-z0-9 _-]{1,30}):\s*([\s\S]+)$/);
        if (!m) return { speaker: '', content: t };
        return { speaker: m[1].trim(), content: m[2].trim() };
    };

    const stableSideForSpeaker = (speaker) => {
        if (!speaker) return 'left';
        let sum = 0;
        for (let i = 0; i < speaker.length; i++) sum += speaker.charCodeAt(i);
        return (sum % 2 === 0) ? 'left' : 'right';
    };

    const renderCue = (cue, currentTime) => {
        const { speaker, content } = splitSpeaker(cue.text);
        const side = stableSideForSpeaker(speaker);
        bubbleEl.classList.toggle('is-right', side === 'right');

        if (speaker) {
            speakerEl.textContent = speaker;
            speakerEl.style.display = 'block';
        } else {
            speakerEl.textContent = '';
            speakerEl.style.display = 'none';
        }

        const duration = Math.max(0.15, cue.end - cue.start);
        const progress = Math.min(1, Math.max(0, (currentTime - cue.start) / duration));
        const plain = content.replace(/\n+/g, ' ').trim();
        const charCount = Math.max(1, Math.floor(plain.length * progress));
        subtitleEl.textContent = plain.slice(0, charCount);
    };

    const tick = () => {
        if (!audio || !cues.length) return;
        const t = audio.currentTime || 0;

        let idx = activeCueIndex;
        if (idx < 0) idx = 0;
        while (idx < cues.length && t > cues[idx].end) idx++;
        while (idx > 0 && t < cues[idx].start) idx--;

        const cue = cues[idx];
        if (cue && t >= cue.start && t <= cue.end) {
            activeCueIndex = idx;
            renderCue(cue, t);
            setStatus(`${Math.floor(t)}s`);
        } else {
            activeCueIndex = idx;
            subtitleEl.textContent = '';
            speakerEl.style.display = 'none';
            setStatus(`${Math.floor(t)}s`);
        }

        if (!audio.paused && !audio.ended) {
            rafId = requestAnimationFrame(tick);
        } else if (audio.ended) {
            toggleBtn.textContent = 'Play';
            setStatus('Finished');
        }
    };

    const startPlayback = async (storyId) => {
        const story = STORIES[storyId];
        if (!story) return;

        cleanupPlayback();

        // Handle comic-style story
        if (story.type === 'comic') {
            startComicStory(storyId, story);
            return;
        }

        openModal();

        titleEl.textContent = story.title;
        imageEl.src = story.imageSrc;
        subtitleEl.textContent = 'Loading…';
        setStatus('');

        try {
            const srtResp = await fetch(story.srtSrc, { cache: 'no-store' });
            if (!srtResp.ok) throw new Error(`Could not load subtitles (${srtResp.status})`);
            const srtText = await srtResp.text();
            cues = parseSrt(srtText);
            if (!cues.length) throw new Error('Subtitles file loaded, but no cues were found.');
        } catch (e) {
            subtitleEl.textContent = 'Could not load subtitles.';
            setStatus(e?.message || 'Missing subtitles file.');
            cues = [];
        }

        audio = new Audio();
        audio.src = story.audioSrc;
        audio.preload = 'auto';

        audio.addEventListener('ended', () => {
            toggleBtn.textContent = 'Play';
        });

        try {
            await audio.play();
            toggleBtn.textContent = 'Pause';
            rafId = requestAnimationFrame(tick);
        } catch (e) {
            toggleBtn.textContent = 'Play';
            subtitleEl.textContent = cues.length ? 'Press Play to start.' : 'Press Play (subtitles missing).';
            setStatus('Autoplay blocked by browser.');
        }
    };

    document.addEventListener('click', (e) => {
        const pill = e.target.closest('.kids-story-pill');
        if (pill) {
            const storyId = pill.getAttribute('data-story-id');
            startPlayback(storyId);
            return;
        }

        const close = e.target.closest('[data-kids-story-close="true"]');
        if (close) {
            closeModal();
        }
    });

    toggleBtn?.addEventListener('click', async () => {
        if (!audio) return;
        if (audio.paused || audio.ended) {
            try {
                await audio.play();
                toggleBtn.textContent = 'Pause';
                rafId = requestAnimationFrame(tick);
            } catch {
                setStatus('Playback blocked.');
            }
        } else {
            audio.pause();
            toggleBtn.textContent = 'Play';
        }
    });

    restartBtn?.addEventListener('click', async () => {
        if (!audio) return;
        audio.currentTime = 0;
        activeCueIndex = -1;
        try {
            await audio.play();
            toggleBtn.textContent = 'Pause';
            rafId = requestAnimationFrame(tick);
        } catch {
            toggleBtn.textContent = 'Play';
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) {
            closeModal();
        }
    });

    // Comic Story Player
    let comicTimeline = null;
    let comicCurrentIndex = 0;
    let comicIsPaused = false;
    let comicTimeoutId = null;

    const MENTAL_HEALTH_SCRIPT = [
        { text: 'Hi! Hello...' },
        { text: 'I am Puppy Tom.' },
        { text: 'I am very happy to meet you today...' },
        { text: 'I like to draw pictures...' },
        { text: 'Do you like drawing too...' },
        { text: 'Look...' },
        { text: 'This is a picture of me...', action: 'show-drawing' },
        { text: 'I drew it myself...' },
        { text: 'Does this picture look like me...' },
        { text: 'Yes... it looks almost like me...' },
        { text: 'It has my ears...' },
        { text: 'It has my tail...' },
        { text: 'But... something is missing...' },
        { text: 'My mind is not here...' },
        { text: 'Do you know what a mind is...' },
        { text: 'Your mind is the place where...' },
        { text: 'you feel happy...' },
        { text: 'you feel sad...' },
        { text: 'you feel scared...' },
        { text: 'you feel proud...' },
        { text: 'We cannot see the mind...' },
        { text: 'but it is always with us...' },
        { text: 'Just like our body needs food...' },
        { text: 'our mind also needs care...' },
        { text: 'When our mind feels good...' },
        { text: 'we feel calm...' },
        { text: 'We feel safe...' },
        { text: 'We feel strong inside...' },
        { text: 'Now...' },
        { text: "let's draw our mind together..." },
        { text: '', action: 'animate-drawing' },
        { text: 'This is my mind picture...', action: 'show-mind' },
        { text: 'My mind feels warm...' },
        { text: 'My mind feels playful...' },
        { text: 'Your mind may look different...' },
        { text: 'and that is okay...' },
        { text: "Now it's your turn...", action: 'show-upload' },
        { text: 'Draw your mind...' },
        { text: 'Show me how it feels today...' },
        { text: '', action: 'wait-upload' },
    ];

    const UPLOAD_COMPLETE_SCRIPT = [
        { text: 'Wow...' },
        { text: 'Thank you for showing me your mind...' },
        { text: 'Look...' },
        { text: 'Our mind pictures are together now...', action: 'show-combined' },
        { text: '' },
        { text: 'See...' },
        { text: 'Every mind is special...' },
        { text: 'Your mind matters...' },
        { text: 'And you matter...' },
        { text: 'I am always happy to listen to you...' },
        { text: '', action: 'end' },
    ];

    const startComicStory = (storyId, story) => {
        const comicModal = document.createElement('div');
        comicModal.id = 'comicStoryModal';
        comicModal.className = 'kids-story-modal is-open';
        comicModal.setAttribute('aria-hidden', 'false');
        
        comicModal.innerHTML = `
            <div class="kids-story-modal__backdrop" data-comic-close="true"></div>
            <div class="kids-story-modal__panel" role="dialog" aria-modal="true">
                <div class="kids-story-modal__header">
                    <h3 class="kids-story-modal__title">${story.title}</h3>
                    <button type="button" class="kids-story-close" data-comic-close="true">Close</button>
                </div>
                
                <div class="comic-story-stage">
                    <div class="comic-visual-area" id="comicVisualArea">
                        <img id="comicDrawingImage" class="comic-visual-image is-visible" src="${story.drawingImageSrc}" alt="Puppy drawing" style="display:block;">
                        <img id="comicMindImage" class="comic-visual-image" src="${story.mindImageSrc}" alt="Mind picture" style="display:none;">
                        
                        <div id="comicUploadArea" class="comic-upload-area" style="display:none;">
                            <input type="file" id="comicUploadInput" accept="image/*" style="display:none;">
                            <label for="comicUploadInput" class="comic-upload-label">Draw your mind!</label>
                            <div class="comic-upload-hint">Click to upload your drawing</div>
                        </div>
                        
                        <div id="comicCombinedImages" class="comic-combined-images" style="display:none;">
                            <img id="comicCombinedMind" src="${story.mindImageSrc}" alt="Puppy's mind">
                            <img id="comicCombinedUser" src="" alt="Your mind">
                        </div>
                    </div>
                    
                    <div class="comic-puppy-container">
                        <div id="comicChatBubble" class="comic-chat-bubble">
                            <div class="comic-bubble-inner">
                                <div id="comicBubbleText" class="comic-bubble-text"></div>
                            </div>
                        </div>
                        <img class="comic-puppy-image" src="${story.puppyImageSrc}" alt="Puppy Tom">
                    </div>
                </div>
                
                <div class="comic-controls">
                    <button type="button" id="comicPrev" class="kids-story-btn">← Prev</button>
                    <button type="button" id="comicToggle" class="kids-story-btn">Pause</button>
                    <button type="button" id="comicNext" class="kids-story-btn">Next →</button>
                    <button type="button" id="comicRestart" class="kids-story-btn">Restart</button>
                    <div id="comicStatus" class="kids-story-status"></div>
                </div>
            </div>
        `;
        
        document.body.appendChild(comicModal);
        document.body.style.overflow = 'hidden';
        
        const bubbleEl = document.getElementById('comicChatBubble');
        const textEl = document.getElementById('comicBubbleText');
        const drawingImg = document.getElementById('comicDrawingImage');
        const mindImg = document.getElementById('comicMindImage');
        const uploadArea = document.getElementById('comicUploadArea');
        const uploadInput = document.getElementById('comicUploadInput');
        const combinedDiv = document.getElementById('comicCombinedImages');
        const combinedUserImg = document.getElementById('comicCombinedUser');
        const toggleBtn = document.getElementById('comicToggle');
        const prevBtn = document.getElementById('comicPrev');
        const nextBtn = document.getElementById('comicNext');
        const restartBtn = document.getElementById('comicRestart');
        const statusEl = document.getElementById('comicStatus');
        
        let userUploadedImage = null;
        
        uploadInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (event) => {
                    userUploadedImage = event.target.result;
                    comicTimeline = UPLOAD_COMPLETE_SCRIPT;
                    comicCurrentIndex = 0;
                    uploadArea.classList.remove('is-visible');
                    setTimeout(() => {
                        uploadArea.style.display = 'none';
                    }, 300);
                    if (!comicIsPaused) {
                        runComicTimeline();
                    }
                };
                reader.readAsDataURL(file);
            }
        });
        
        uploadArea.addEventListener('click', () => {
            uploadInput.click();
        });
        
        comicModal.addEventListener('click', (e) => {
            if (e.target.closest('[data-comic-close="true"]')) {
                cleanupComicStory();
            }
        });
        
        toggleBtn.addEventListener('click', () => {
            comicIsPaused = !comicIsPaused;
            toggleBtn.textContent = comicIsPaused ? 'Play' : 'Pause';
            if (!comicIsPaused) {
                runComicTimeline();
            } else {
                if (comicTimeoutId) {
                    clearTimeout(comicTimeoutId);
                    comicTimeoutId = null;
                }
            }
        });
        
        prevBtn.addEventListener('click', () => {
            if (comicTimeoutId) {
                clearTimeout(comicTimeoutId);
                comicTimeoutId = null;
            }
            comicIsPaused = true;
            toggleBtn.textContent = 'Play';
            if (comicCurrentIndex > 0) {
                comicCurrentIndex--;
                displayCurrentLine();
            }
        });
        
        nextBtn.addEventListener('click', () => {
            if (comicTimeoutId) {
                clearTimeout(comicTimeoutId);
                comicTimeoutId = null;
            }
            comicCurrentIndex++;
            if (comicCurrentIndex < comicTimeline.length) {
                displayCurrentLine();
            }
            comicIsPaused = true;
            toggleBtn.textContent = 'Play';
        });
        
        restartBtn.addEventListener('click', () => {
            cleanupComicStory();
            startComicStory(storyId, story);
        });
        
        const handleComicEscape = (e) => {
            if (e.key === 'Escape') {
                cleanupComicStory();
            }
        };
        document.addEventListener('keydown', handleComicEscape);
        
        function cleanupComicStory() {
            if (comicTimeoutId) {
                clearTimeout(comicTimeoutId);
                comicTimeoutId = null;
            }
            const modal = document.getElementById('comicStoryModal');
            if (modal) {
                modal.remove();
            }
            document.body.style.overflow = '';
            document.removeEventListener('keydown', handleComicEscape);
            comicTimeline = null;
            comicCurrentIndex = 0;
            comicIsPaused = false;
        }
        
        function showText(text) {
            if (!text) {
                bubbleEl.classList.remove('is-visible');
                return;
            }
            textEl.textContent = text;
            bubbleEl.classList.add('is-visible');
        }
        
        function executeAction(action) {
            switch(action) {
                case 'show-drawing':
                    break;
                case 'pause':
                    break;
                case 'soft-pause':
                    break;
                case 'animate-drawing':
                    break;
                case 'show-mind':
                    drawingImg.classList.remove('is-visible');
                    setTimeout(() => {
                        drawingImg.style.display = 'none';
                        mindImg.style.display = 'block';
                        setTimeout(() => {
                            mindImg.classList.add('is-visible');
                        }, 50);
                    }, 300);
                    break;
                case 'show-upload':
                    uploadArea.style.display = 'block';
                    setTimeout(() => {
                        uploadArea.classList.add('is-visible');
                    }, 50);
                    break;
                case 'wait-upload':
                    comicIsPaused = true;
                    toggleBtn.textContent = 'Waiting...';
                    toggleBtn.disabled = true;
                    statusEl.textContent = 'Waiting for your drawing...';
                    return;
                case 'show-combined':
                    if (userUploadedImage) {
                        mindImg.classList.remove('is-visible');
                        setTimeout(() => {
                            mindImg.style.display = 'none';
                            combinedUserImg.src = userUploadedImage;
                            combinedDiv.style.display = 'flex';
                            setTimeout(() => {
                                combinedDiv.classList.add('is-visible');
                            }, 50);
                        }, 300);
                    }
                    break;
                case 'end':
                    statusEl.textContent = 'Story complete!';
                    toggleBtn.textContent = 'Done';
                    return;
            }
        }
        
        function displayCurrentLine() {
            if (!comicTimeline || comicCurrentIndex >= comicTimeline.length) {
                return;
            }
            
            const current = comicTimeline[comicCurrentIndex];
            showText(current.text);
            
            if (current.action) {
                executeAction(current.action);
                if (current.action === 'wait-upload' || current.action === 'end') {
                    return;
                }
            }
            
            statusEl.textContent = `Line ${comicCurrentIndex + 1} of ${comicTimeline.length}`;
        }
        
        function runComicTimeline() {
            if (comicIsPaused || !comicTimeline) return;
            
            displayCurrentLine();
            comicCurrentIndex++;
            comicTimeoutId = setTimeout(() => {
                runComicTimeline();
            }, 2500);
        }
        
        toggleBtn.disabled = false;
        comicTimeline = MENTAL_HEALTH_SCRIPT;
        comicCurrentIndex = 0;
        comicIsPaused = false;
        runComicTimeline();
    };
})();
</script>
</body>
</html>
