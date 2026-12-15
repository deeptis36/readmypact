<script setup lang="ts">
import AccountDialog from './components/AccountDialog.vue'
import { onMounted, onUnmounted, ref } from 'vue'

const examples = [
  {
    name: 'Fine print',
    title: 'A promise on page one. A catch on page six.',
    clauses: [
      { label: 'Page 1 · Termination', text: 'Either party may cancel with ', mark: '30 days’ notice' },
      { label: 'Page 6 · Early termination', text: 'If the customer cancels in the first six months, ', mark: 'the remaining fees for that period become due' },
    ],
    note: 'You can cancel with notice, but you may still owe fees for part of the term.',
    question: '“If I cancel in month two, exactly how much will I owe?”',
  },
  {
    name: 'What changed',
    title: 'Same work. A longer wait for payment.',
    clauses: [
      { label: 'Proposal · § 3', text: 'Payment is due ', mark: 'on delivery' },
      { label: 'Final draft · § 4.2', text: 'Payment is due ', mark: '45 days after written approval' },
    ],
    note: 'The 45 days start only after written approval. Section 4.2 gives the client no time limit to approve your work.',
    question: '“How soon after delivery will you approve my work in writing?”',
  },
  {
    name: 'Source check',
    title: 'A different version. An unconfirmed source.',
    clauses: [
      { label: 'Version · § 4.2', text: 'Payment terms differ from ', mark: 'your trusted proposal' },
      { label: 'Issuer check', text: 'Independent confirmation of this draft is ', mark: 'missing' },
    ],
    note: 'The payment terms changed, and the issuer hasn’t independently confirmed this version. Contact the issuer through a channel you trust.',
    question: '“Did you issue this exact draft with the new payment terms?”',
  },
] as const

const checks = [
  {
    title: 'Can I trust this copy?',
    text: 'See whether it matches a trusted copy and whether the issuer has independently confirmed this version. If the source is unverified or a key term has changed, see what to check before you sign or pay.',
  },
  {
    title: 'What’s easy to miss?',
    text: 'Find restrictions in footnotes, appendices, and small-print conditions. Jump to the page and clause instead of hunting through the document.',
  },
  {
    title: 'What am I actually agreeing to?',
    text: 'See what you get, what you owe, what’s excluded, and what the contract leaves unclear. If you provide the agreed proposal or an earlier draft, see which terms changed or disappeared.',
  },
  {
    title: 'Does another clause change the promise?',
    text: 'Read the promise and the exception side by side. If two clauses conflict and the agreement doesn’t clearly say which takes priority, see the question you need to ask.',
  },
  {
    title: 'What should I track after signing?',
    text: 'Find renewal dates, notice periods, and other commitments. Confirm them first, then set reminders and keep links to proof of completion.',
  },
]

const selected = ref(0)
const sample = ref<HTMLElement>()
const motion = window.matchMedia('(prefers-reduced-motion: reduce)')
const playing = ref(!motion.matches)
const visible = ref(false)
const pageActive = ref(!document.hidden)
const replay = ref(0)
let observer: IntersectionObserver

function visibilityChanged() {
  pageActive.value = !document.hidden
}

function motionChanged() {
  if (motion.matches) playing.value = false
}

onMounted(() => {
  observer = new IntersectionObserver(([entry]) => {
    visible.value = !!entry?.isIntersecting && entry.intersectionRatio >= 0.25
  }, { threshold: 0.25 })
  observer.observe(sample.value!)
  document.addEventListener('visibilitychange', visibilityChanged)
  motion.addEventListener('change', motionChanged)
})

onUnmounted(() => {
  observer.disconnect()
  document.removeEventListener('visibilitychange', visibilityChanged)
  motion.removeEventListener('change', motionChanged)
})

function selectExample(index: number) {
  playing.value = false
  selected.value = index
  replay.value++
}

function startTour() {
  selected.value = 0
  replay.value++
  playing.value = !motion.matches
}

function advance() {
  if (playing.value) selected.value = (selected.value + 1) % examples.length
}

const tabs = ref<HTMLButtonElement[]>([])

function navigate(event: KeyboardEvent) {
  const count = examples.length
  let next = selected.value
  switch (event.key) {
    case 'ArrowRight': next = (next + 1) % count; break
    case 'ArrowLeft': next = (next + count - 1) % count; break
    case 'Home': next = 0; break
    case 'End': next = count - 1; break
    default: return
  }
  event.preventDefault()
  selectExample(next)
  tabs.value[next]?.focus()
}
</script>

<template>
  <a class="skip" href="#main">Skip to content</a>
  <header id="top">
    <div class="wrap bar">
      <a class="brand" href="#top"><img src="/favicon.svg?v=2" alt="" width="33" height="36">ReadMyPact</a>
      <nav aria-label="Main">
        <a href="#how-it-works">How it works</a>
        <a href="#sample" @click="startTour">Sample review</a>
        <a href="#privacy">Privacy</a>
      </nav>
      <AccountDialog />
    </div>
  </header>
  <main id="main">
    <div class="stage">
      <svg class="contours" viewBox="0 0 1600 760" preserveAspectRatio="none" aria-hidden="true">
        <g class="tide">
          <path v-for="n in 38" :key="n"
            :d="`M-80 ${610+n*6} C320 ${790+n*5} 430 ${530+n*11} 830 ${660+n*4} S1420 ${690-n*13} 1700 ${230+n*9}`"/>
        </g>
        <g class="arc">
          <path v-for="n in 32" :key="n"
            :d="`M${620+n*13} -60 Q${1100+n*5} ${400+n*12} 1670 ${20+n*8}`"/>
        </g>
      </svg>
      <section class="wrap hero" aria-labelledby="headline">
        <div class="intro">
          <h1 id="headline">Know what <em>you’re signing.</em></h1>
          <p class="lead">A contract can look official and still be unverified. It can promise one thing on page one and limit it in the fine print.</p>
          <p class="lead"><strong>ReadMyPact helps you see what the agreement says, what you might have missed, and what you should verify before you sign.</strong></p>
          <a class="primary" href="#sample" @click="startTour">View a sample review
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v17m-7-7 7 7 7-7"/></svg>
          </a>
          <p class="assurance">Fictional agreement. No upload needed.</p>
        </div>
        <div class="papers" aria-hidden="true">
          <div v-for="clause in examples[0].clauses" :key="clause.label" class="sheet">
            <div class="paper-title">
              <svg viewBox="0 0 24 24"><path d="M4 2h10l6 6v14H4zM14 2v6h6M8 12h8M8 16h5"/></svg>
              {{ clause.label }}
            </div>
            <i></i><i></i>
            <p>“{{ clause.text }}<mark>{{ clause.mark }}</mark>.”</p>
            <i></i><i></i>
          </div>
          <svg class="connector" viewBox="0 0 100 140">
            <path d="M22 6C-22 88 112 99 75 36C51 1 5 98 86 125" stroke-dasharray="5 6"/>
            <path d="m66 130 23-4-9-20"/>
          </svg>
        </div>
      </section>
    </div>

    <section class="wrap process" id="how-it-works" aria-labelledby="steps-title">
      <h2 id="steps-title">Five checks for your next agreement</h2>
      <ol>
        <li v-for="check in checks" :key="check.title">
          <h3>{{ check.title }}</h3>
          <p>{{ check.text }}</p>
        </li>
      </ol>
    </section>

    <div class="demo">
      <section id="sample" class="wrap" ref="sample" :class="{ away: !visible || !pageActive }" tabindex="-1" aria-labelledby="sample-title">
        <div class="doc-heading">
          <svg viewBox="0 0 32 36" aria-hidden="true">
            <path d="M5 2h14l8 8v24H5zM19 2v9h8M10 17h12M10 22h12M10 27h7"/>
          </svg>
          <h2 id="sample-title">Sample review</h2>
          <p>Fictional sample</p>
        </div>
        <div role="tablist" aria-label="Sample clauses" @keydown="navigate" @focusin="playing = false">
          <button v-for="(example, i) in examples" :id="'tab-' + i" :key="example.name"
            ref="tabs" role="tab" :aria-selected="selected === i" aria-controls="review"
            :tabindex="selected === i ? 0 : -1" @click="selectExample(i)">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path v-if="i === 1" d="M3 7h17l-4-4m5 14H4l4 4"/>
              <g v-else-if="i === 0"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></g>
              <path v-else d="m12 2 9 4v6q0 6-9 10-9-4-9-10V6zM8 12l3 3 5-6"/>
            </svg>
            {{ example.name }}
          </button>
        </div>
        <div id="review" role="tabpanel" tabindex="0" :aria-labelledby="'tab-' + selected"
          @focus="playing = false">
          <!-- Stack all drafts so longer clauses never move the controls. -->
          <div v-for="(example, index) in examples" :key="example.name"
            class="finding" :inert="selected !== index" :aria-hidden="selected !== index">
            <div :key="replay" :class="['comparison', { diff: index === 1 }]">
              <h3 class="example-title">{{ example.title }}</h3>
              <div v-for="(clause, i) in example.clauses" :key="clause.label" class="clause">
                <p class="label">
                  <svg v-if="index === 1" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M3 8h10"/><path v-if="i" d="M8 3v10"/>
                  </svg>
                  {{ clause.label }}
                </p>
                <p class="quote">{{ index === 2 ? '' : '“' }}{{ clause.text }}<del v-if="index === 1 && i === 0">{{ clause.mark }}</del><mark v-else-if="i">{{ clause.mark }}</mark><span v-else>{{ clause.mark }}</span>.{{ index === 2 ? '' : '”' }}</p>
              </div>
              <div class="note">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 17c0-4-4-4-4-9a7 7 0 0 1 14 0c0 5-4 5-4 9zM9 20h6m-5 3h4M12 17v-6l-2-2m2 2 2-2"/></svg>
                <div><h4>What ReadMyPact flags</h4><p>{{ example.note }}</p></div>
              </div>
              <div class="note ask">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h18v14H9l-6 5zM9 8a3 3 0 1 1 4 3l-1 1m0 2v.1"/></svg>
                <div><h4>What to ask before signing</h4><p>{{ example.question }}</p></div>
              </div>
            </div>
          </div>
        </div>
        <div class="playback">
          <button type="button" @click="playing = !playing">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path v-if="playing" d="M8 6v12M16 6v12" stroke-width="3"/>
              <path v-else d="M8 5v14l11-7z" fill="currentColor"/>
            </svg>
            {{ playing ? 'Pause' : 'Play' }} tour
          </button>
          <div class="progress" aria-hidden="true">
            <span v-for="(_, i) in examples" :key="i" :class="{ complete: i < selected }">
              <i v-if="selected === i" :key="replay" :class="{ paused: !playing }" @animationend="advance"></i>
            </span>
          </div>
          <span class="count">0{{ selected + 1 }} / 03</span>
        </div>
      </section>
    </div>

    <section id="privacy" class="wrap detail" aria-labelledby="privacy-title">
      <h2 id="privacy-title">Your documents are encrypted.</h2>
      <div>
        <p>ReadMyPact automatically encrypts uploaded documents. You can see filenames when signed in. To open a document, confirm your account password or verify with Google if you signed up through Google. Local checks stay on this server. Choosing ReadMyPact review sends extracted text to Groq for analysis. ReadMyPact shows what it could and couldn’t verify. It doesn’t certify that a document is genuine or replace legal advice.</p>
        <a class="primary" href="#sample" @click="startTour">Explore the sample review
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21V4m-7 7 7-7 7 7"/></svg>
        </a>
      </div>
    </section>
  </main>
  <footer><div class="wrap bar"><span>ReadMyPact</span><a href="#top">Back to top ↑</a></div></footer>
</template>
