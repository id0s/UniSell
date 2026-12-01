<script setup lang="ts">
interface OrbitCard {
  title: string;
  short: string;
  sub: string;
  query: string;
  image: string;
  glow: string;
  accent: string;
}

const router = useRouter();

const cards: OrbitCard[] = [
  {
    title: 'Mobile Legends',
    short: 'MLBB',
    sub: 'Diamonds',
    query: 'mobile legend',
    image: '/orbit/mlbb.jpg',
    glow: '#3B82F6',
    accent: '#93C5FD',
  },
  {
    title: 'DANA',
    short: 'DANA',
    sub: 'E-Wallet',
    query: 'dana',
    image: '/orbit/dana.jpg',
    glow: '#0EA5E9',
    accent: '#7DD3FC',
  },
  {
    title: 'Free Fire',
    short: 'FF',
    sub: 'Top-Up DM',
    query: 'free fire',
    image: '/orbit/freefire.jpg',
    glow: '#F97316',
    accent: '#FDBA74',
  },
  {
    title: 'Token PLN',
    short: 'PLN',
    sub: 'Listrik',
    query: 'pln',
    image: '/orbit/pln.jpg',
    glow: '#06B6D4',
    accent: '#67E8F9',
  },
  {
    title: 'PUBG Mobile',
    short: 'PUBG',
    sub: 'UC Instan',
    query: 'pubg',
    image: '/orbit/pubg.jpg',
    glow: '#EAB308',
    accent: '#FDE047',
  },
  {
    title: 'GoPay',
    short: 'GOPAY',
    sub: 'Saldo',
    query: 'gopay',
    image: '/orbit/gopay.jpg',
    glow: '#0284C7',
    accent: '#7DD3FC',
  },
  {
    title: 'Telkomsel',
    short: 'PULSA',
    sub: 'Pulsa & Data',
    query: 'telkomsel',
    image: '/orbit/telkomsel.jpg',
    glow: '#EF4444',
    accent: '#FCA5A5',
  },
  {
    title: 'Genshin Impact',
    short: 'GENSHIN',
    sub: 'Genesis',
    query: 'genshin',
    image: '/orbit/genshin.jpg',
    glow: '#6366F1',
    accent: '#A5B4FC',
  },
  {
    title: 'OVO',
    short: 'OVO',
    sub: 'E-Money',
    query: 'ovo',
    image: '/orbit/ovo.jpg',
    glow: '#8B5CF6',
    accent: '#C4B5FD',
  },
  {
    title: 'Roblox',
    short: 'ROBUX',
    sub: 'Voucher',
    query: 'roblox',
    image: '/orbit/roblox.jpg',
    glow: '#94A3B8',
    accent: '#E2E8F0',
  },
];

const stageRef = ref<HTMLElement | null>(null);
const backCanvasRef = ref<HTMLCanvasElement | null>(null);
const frontCanvasRef = ref<HTMLCanvasElement | null>(null);
const activeIndex = ref(0);
const headTransform = ref('translateX(0px) rotate(0deg)');

let rafId = 0;
let rotation = 0;
let isDragging = false;
let dragMoved = false;
let startX = 0;
let startY = 0;
let lastX = 0;
let startScrollY = 0;
let downAt = 0;

const activeCard = computed(() => cards[activeIndex.value] ?? cards[0]);

function onPointerDown(e: PointerEvent) {
  isDragging = true;
  dragMoved = false;
  startX = e.clientX;
  startY = e.clientY;
  lastX = e.clientX;
  startScrollY = window.scrollY;
  downAt = Date.now();
  // Avoid capturing touch pointer so native mobile vertical scrolling stays smooth
  if (e.pointerType !== 'touch') {
    stageRef.value?.setPointerCapture(e.pointerId);
  }
}

function onPointerMove(e: PointerEvent) {
  if (!isDragging) return;
  const totalDx = Math.abs(e.clientX - startX);
  const totalDy = Math.abs(e.clientY - startY);
  if (totalDx > 6 || totalDy > 6) {
    dragMoved = true;
  }
  // If user is scrolling vertically on touch, let the page scroll without spinning
  if (e.pointerType === 'touch' && totalDy > totalDx) {
    return;
  }
  const dx = e.clientX - lastX;
  lastX = e.clientX;
  rotation += dx * 0.008;
}

function onPointerCancel() {
  isDragging = false;
  dragMoved = true;
}

function onPointerUp(e: PointerEvent) {
  const wasDragging = isDragging;
  isDragging = false;
  const movedDist = Math.hypot(e.clientX - startX, e.clientY - startY);
  const scrolledDist = Math.abs(window.scrollY - startScrollY);
  const pressDuration = Date.now() - downAt;

  // Only treat as an intentional tap/click if finger/mouse barely moved and page did not scroll
  if (wasDragging && !dragMoved && movedDist < 8 && scrolledDist < 4 && pressDuration < 260) {
    const card = activeCard.value;
    if (card?.query) {
      router.push(`/products?q=${encodeURIComponent(card.query)}`);
    } else {
      router.push('/products');
    }
  }
}

function drawRoundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function renderCardTextureCanvas(card: OrbitCard, img: HTMLImageElement | null): HTMLCanvasElement {
  const W = 360;
  const H = 440;
  const c = document.createElement('canvas');
  c.width = W;
  c.height = H;
  const ctx = c.getContext('2d')!;

  ctx.clearRect(0, 0, W, H);
  ctx.save();
  drawRoundedRect(ctx, 4, 4, W - 8, H - 8, 42);
  ctx.clip();

  // Base fallback fill
  ctx.fillStyle = '#0f172a';
  ctx.fillRect(0, 0, W, H);

  // Full-bleed HD product artwork (cover fit)
  if (img && img.naturalWidth > 0) {
    const scale = Math.max(W / img.naturalWidth, H / img.naturalHeight);
    const dw = img.naturalWidth * scale;
    const dh = img.naturalHeight * scale;
    ctx.drawImage(img, (W - dw) / 2, (H - dh) / 2, dw, dh);
  }

  // Sleek bottom dark gradient for crisp legibility
  const grad = ctx.createLinearGradient(0, H * 0.35, 0, H);
  grad.addColorStop(0, 'rgba(6, 10, 20, 0)');
  grad.addColorStop(0.55, 'rgba(6, 10, 20, 0.58)');
  grad.addColorStop(1, 'rgba(6, 10, 20, 0.94)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, W, H);

  // Glossy curved-glass sheen
  const sheen = ctx.createLinearGradient(0, 0, W, H * 0.7);
  sheen.addColorStop(0, 'rgba(255, 255, 255, 0.24)');
  sheen.addColorStop(0.35, 'rgba(255, 255, 255, 0.04)');
  sheen.addColorStop(0.6, 'rgba(255, 255, 255, 0)');
  ctx.fillStyle = sheen;
  ctx.fillRect(0, 0, W, H);

  // Crisp HiDPI typography
  ctx.font = '800 34px "Plus Jakarta Sans", system-ui, sans-serif';
  ctx.fillStyle = '#FFFFFF';
  ctx.shadowColor = 'rgba(0,0,0,0.65)';
  ctx.shadowBlur = 10;
  ctx.fillText(card.title, 26, H - 64, W - 52);

  ctx.shadowBlur = 0;
  ctx.font = '600 25px "Plus Jakarta Sans", system-ui, sans-serif';
  ctx.fillStyle = card.accent;
  ctx.fillText(card.sub, 26, H - 28, W - 52);

  ctx.restore();

  // Crisp glowing curved rim border
  drawRoundedRect(ctx, 5, 5, W - 10, H - 10, 41);
  ctx.lineWidth = 4;
  ctx.strokeStyle = 'rgba(255, 255, 255, 0.34)';
  ctx.stroke();

  return c;
}

onMounted(() => {
  const stage = stageRef.value;
  const backCanvas = backCanvasRef.value;
  const frontCanvas = frontCanvasRef.value;
  if (!stage || !backCanvas || !frontCanvas) return;

  const backCtx = backCanvas.getContext('2d');
  const frontCtx = frontCanvas.getContext('2d');
  if (!backCtx || !frontCtx) return;

  // Single offscreen WebGL canvas -> renders physically curved 3D cylinder meshes
  const glCanvas = document.createElement('canvas');
  const gl = glCanvas.getContext('webgl', {
    alpha: true,
    antialias: true,
    premultipliedAlpha: true,
  });
  if (!gl) return;

  const vsSource = `
    attribute vec3 aPos;
    attribute vec2 aUv;
    uniform mat4 uProj;
    uniform float uRotY;
    uniform float uCamZ;
    uniform float uCamY;
    uniform float uIntro;
    varying vec2 vUv;
    varying float vWorldZ;
    void main() {
      float c = cos(uRotY);
      float s = sin(uRotY);
      vec3 p = vec3(
        aPos.x * c + aPos.z * s,
        aPos.y,
        -aPos.x * s + aPos.z * c
      );
      // Smooth popup emergence from the chibi's glowing orb into the 3D crown
      vec3 orbOrigin = vec3(0.78, -0.18, 0.2);
      p = mix(orbOrigin, p, uIntro);
      vWorldZ = p.z;
      vUv = aUv;
      vec3 camP = vec3(p.x, p.y - uCamY, p.z - uCamZ);
      gl_Position = uProj * vec4(camP, 1.0);
    }
  `;

  const fsSource = `
    precision mediump float;
    uniform sampler2D uTex;
    uniform float uPass;
    uniform float uRadius;
    varying vec2 vUv;
    varying float vWorldZ;
    void main() {
      if (uPass < 0.5 && vWorldZ >= 0.0) discard;
      if (uPass >= 0.5 && vWorldZ < 0.0) discard;
      vec4 tex = texture2D(uTex, vUv);
      if (tex.a < 0.02) discard;
      float depth = clamp((vWorldZ + uRadius) / (2.0 * uRadius), 0.0, 1.0);
      float alphaScale = mix(0.42, 1.0, depth);
      gl_FragColor = vec4(tex.rgb * alphaScale, tex.a * alphaScale);
    }
  `;

  function compile(type: number, src: string) {
    const sh = gl!.createShader(type)!;
    gl!.shaderSource(sh, src);
    gl!.compileShader(sh);
    return sh;
  }

  const prog = gl.createProgram()!;
  gl.attachShader(prog, compile(gl.VERTEX_SHADER, vsSource));
  gl.attachShader(prog, compile(gl.FRAGMENT_SHADER, fsSource));
  gl.linkProgram(prog);
  gl.useProgram(prog);

  const aPos = gl.getAttribLocation(prog, 'aPos');
  const aUv = gl.getAttribLocation(prog, 'aUv');
  const uProj = gl.getUniformLocation(prog, 'uProj');
  const uRotY = gl.getUniformLocation(prog, 'uRotY');
  const uCamZ = gl.getUniformLocation(prog, 'uCamZ');
  const uCamY = gl.getUniformLocation(prog, 'uCamY');
  const uIntro = gl.getUniformLocation(prog, 'uIntro');
  const uPass = gl.getUniformLocation(prog, 'uPass');
  const uRadius = gl.getUniformLocation(prog, 'uRadius');
  const uTex = gl.getUniformLocation(prog, 'uTex');

  // Build physically BENT curved-cylinder mesh for each of the 10 cards (16 curved segments per card!)
  const R = 1.46;
  const CARD_H = 0.94;
  const Y_CENTER = 0.64;
  const ARC_SPAN = 0.50; // ~28.6 deg curved panel per card
  const SEG = 16;

  interface CardMesh {
    buf: WebGLBuffer;
    uvBuf: WebGLBuffer;
    count: number;
    tex: WebGLTexture;
    baseAngle: number;
  }

  const meshes: CardMesh[] = cards.map((card, i) => {
    const baseAngle = (i / cards.length) * Math.PI * 2;
    const verts: number[] = [];
    const uvs: number[] = [];

    for (let s = 0; s < SEG; s++) {
      const u0 = s / SEG;
      const u1 = (s + 1) / SEG;
      const th0 = baseAngle + (u0 - 0.5) * ARC_SPAN;
      const th1 = baseAngle + (u1 - 0.5) * ARC_SPAN;

      const x0 = R * Math.sin(th0);
      const z0 = R * Math.cos(th0);
      const x1 = R * Math.sin(th1);
      const z1 = R * Math.cos(th1);
      const yTop = Y_CENTER + CARD_H / 2;
      const yBot = Y_CENTER - CARD_H / 2;

      // Two triangles forming curved quad segment
      verts.push(
        x0, yTop, z0,
        x0, yBot, z0,
        x1, yTop, z1,
        x1, yTop, z1,
        x0, yBot, z0,
        x1, yBot, z1
      );
      uvs.push(
        u0, 0,
        u0, 1,
        u1, 0,
        u1, 0,
        u0, 1,
        u1, 1
      );
    }

    const buf = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(verts), gl.STATIC_DRAW);

    const uvBuf = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, uvBuf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(uvs), gl.STATIC_DRAW);

    const tex = gl.createTexture()!;
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, 1);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);

    // Initial fallback upload before image loads
    const initTex = renderCardTextureCanvas(card, null);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, initTex);

    // Load real 512x512 HD product image and re-upload crisp texture
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => {
      const texCanvas = renderCardTextureCanvas(card, img);
      gl.bindTexture(gl.TEXTURE_2D, tex);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, texCanvas);
    };
    img.src = card.image;

    return { buf, uvBuf, count: SEG * 6, tex, baseAngle };
  });

  function makePerspective(fovRad: number, aspect: number, near: number, far: number) {
    const f = 1.0 / Math.tan(fovRad / 2);
    const nf = 1 / (near - far);
    return new Float32Array([
      f / aspect, 0, 0, 0,
      0, f, 0, 0,
      0, 0, (far + near) * nf, -1,
      0, 0, 2 * far * near * nf, 0,
    ]);
  }

  let cw = 0;
  let ch = 0;
  function syncSize() {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const w = Math.max(frontCanvas!.clientWidth || stage!.clientWidth || 440, 200);
    const h = Math.max(frontCanvas!.clientHeight || stage!.clientHeight || 420, 200);
    const pw = Math.round(w * dpr);
    const ph = Math.round(h * dpr);
    if (pw !== cw || ph !== ch) {
      cw = pw;
      ch = ph;
      glCanvas.width = pw;
      glCanvas.height = ph;
      backCanvas!.width = pw;
      backCanvas!.height = ph;
      frontCanvas!.width = pw;
      frontCanvas!.height = ph;
      gl!.viewport(0, 0, pw, ph);
    }
  }

  gl.enable(gl.DEPTH_TEST);
  gl.enable(gl.BLEND);
  gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);

  function drawPass(passVal: number) {
    gl!.clearColor(0, 0, 0, 0);
    gl!.clear(gl!.COLOR_BUFFER_BIT | gl!.DEPTH_BUFFER_BIT);
    gl!.uniform1f(uPass, passVal);

    // Draw back-to-front per card for crisp alpha blending
    const ordered = meshes
      .map((m, idx) => ({ m, z: Math.cos(m.baseAngle + rotation), idx }))
      .sort((a, b) => a.z - b.z);

    for (const item of ordered) {
      const m = item.m;
      gl!.bindBuffer(gl!.ARRAY_BUFFER, m.buf);
      gl!.enableVertexAttribArray(aPos);
      gl!.vertexAttribPointer(aPos, 3, gl!.FLOAT, false, 0, 0);

      gl!.bindBuffer(gl!.ARRAY_BUFFER, m.uvBuf);
      gl!.enableVertexAttribArray(aUv);
      gl!.vertexAttribPointer(aUv, 2, gl!.FLOAT, false, 0, 0);

      gl!.activeTexture(gl!.TEXTURE0);
      gl!.bindTexture(gl!.TEXTURE_2D, m.tex);
      gl!.uniform1i(uTex, 0);

      gl!.drawArrays(gl!.TRIANGLES, 0, m.count);
    }
  }

  const introStart = performance.now();
  function easeOutBack(t: number) {
    const c1 = 1.45;
    const c3 = c1 + 1;
    return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
  }

  function animate() {
    syncSize();
    if (!isDragging) {
      rotation += 0.0052;
    }

    const elapsed = (performance.now() - introStart) / 950;
    const introVal = elapsed >= 1 ? 1 : easeOutBack(Math.max(0, elapsed));

    const aspect = cw / Math.max(ch, 1);
    const isMobile = (stage!.clientWidth || 400) < 500;
    const proj = makePerspective((isMobile ? 44 : 41) * (Math.PI / 180), aspect, 0.1, 40);

    gl!.uniformMatrix4fv(uProj, false, proj);
    gl!.uniform1f(uRotY, rotation);
    gl!.uniform1f(uCamZ, isMobile ? 4.75 : 4.10);
    gl!.uniform1f(uCamY, isMobile ? 0.10 : 0.14);
    gl!.uniform1f(uIntro, introVal);
    gl!.uniform1f(uRadius, R);

    // Pass 0: Back half of curved cylinder (behind VR character)
    drawPass(0.0);
    backCtx!.clearRect(0, 0, cw, ch);
    backCtx!.drawImage(glCanvas, 0, 0);

    // Pass 1: Front half of curved cylinder (in front of VR character)
    drawPass(1.0);
    frontCtx!.clearRect(0, 0, cw, ch);
    frontCtx!.drawImage(glCanvas, 0, 0);

    // Track front-most card for visor reflection & subtle head follow
    let bestCos = -2;
    let frontIdx = 0;
    let frontSin = 0;
    for (let i = 0; i < cards.length; i++) {
      const a = (i / cards.length) * Math.PI * 2 + rotation;
      const c = Math.cos(a);
      if (c > bestCos) {
        bestCos = c;
        frontIdx = i;
        frontSin = Math.sin(a);
      }
    }

    const lookAngle = frontSin * 9;
    const lookShiftX = frontSin * 4;
    headTransform.value = `translateX(${lookShiftX.toFixed(1)}px) rotate(${lookAngle.toFixed(1)}deg)`;
    if (frontIdx !== activeIndex.value) {
      activeIndex.value = frontIdx;
    }

    rafId = window.requestAnimationFrame(animate);
  }

  rafId = window.requestAnimationFrame(animate);
});

onBeforeUnmount(() => {
  if (rafId) window.cancelAnimationFrame(rafId);
});
</script>

<template>
  <div
    ref="stageRef"
    class="hero-orbit-stage relative w-full h-[300px] sm:h-[365px] overflow-visible select-none"
    @pointerdown="onPointerDown"
    @pointermove="onPointerMove"
    @pointerup="onPointerUp"
    @pointercancel="onPointerCancel"
  >
    <!-- Mystic Dual-Tone Gravity Aura behind throne & crown -->
    <div
      class="magic-aura pointer-events-none absolute left-1/2 top-[44%] -translate-x-1/2 -translate-y-1/2 w-72 sm:w-88 h-64 rounded-full blur-3xl transition-all duration-500"
      :style="{
        background: `radial-gradient(circle, rgba(139,92,246,0.34) 0%, ${activeCard.glow}33 45%, transparent 72%)`,
        zIndex: 1,
      }"
    />

    <!-- Rotating Arcane Gravity Magic Circle behind chibi -->
    <div
      class="pointer-events-none absolute left-1/2 top-[56%] -translate-x-1/2 -translate-y-1/2 w-[250px] h-[250px] sm:w-[300px] sm:h-[300px]"
      style="z-index: 12;"
    >
      <svg class="magic-ring-outer w-full h-full" viewBox="0 0 300 300" fill="none">
        <defs>
          <linearGradient id="ksMagicStroke" x1="0" y1="0" x2="300" y2="300" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stop-color="#A855F7" stop-opacity="0.7" />
            <stop offset="50%" stop-color="#60A5FA" stop-opacity="0.45" />
            <stop offset="100%" stop-color="#C084FC" stop-opacity="0.7" />
          </linearGradient>
        </defs>
        <circle cx="150" cy="150" r="138" stroke="url(#ksMagicStroke)" stroke-width="1.2" stroke-dasharray="10 6 2 6" />
        <circle cx="150" cy="150" r="126" stroke="url(#ksMagicStroke)" stroke-width="0.9" opacity="0.65" />
        <!-- 8-point arcane geometric star -->
        <polygon points="150,24 176,124 276,150 176,176 150,276 124,176 24,150 124,124" stroke="url(#ksMagicStroke)" stroke-width="0.9" opacity="0.4" />
        <rect x="61" y="61" width="178" height="178" stroke="url(#ksMagicStroke)" stroke-width="0.8" opacity="0.32" />
        <rect x="61" y="61" width="178" height="178" transform="rotate(45 150 150)" stroke="url(#ksMagicStroke)" stroke-width="0.8" opacity="0.32" />
        <!-- Cardinal rune dots -->
        <circle cx="150" cy="12" r="3" fill="#C084FC" />
        <circle cx="288" cy="150" r="3" fill="#60A5FA" />
        <circle cx="150" cy="288" r="3" fill="#C084FC" />
        <circle cx="12" cy="150" r="3" fill="#60A5FA" />
      </svg>

      <svg class="magic-ring-inner absolute inset-0 w-full h-full" viewBox="0 0 300 300" fill="none">
        <circle cx="150" cy="150" r="96" stroke="#A78BFA" stroke-width="1" stroke-dasharray="4 10" opacity="0.55" />
        <circle cx="150" cy="150" r="84" stroke="#60A5FA" stroke-width="0.8" opacity="0.35" />
      </svg>
    </div>

    <!-- Back Half of Physically Curved 3D Cylinder (behind character) -->
    <canvas
      ref="backCanvasRef"
      class="orbit-canvas pointer-events-none"
      style="z-index: 20;"
    />

    <!-- Central Dark-Commander Chibi Mascot + Locked Orb Magic Emitter -->
    <div class="center-character">
      <img
        src="/hero-mascot.png"
        alt="Maskot KodosShop"
        class="mascot-img"
        draggable="false"
      />

      <!-- Magic Popup Stream originating directly from the blue-purple orb in his palm -->
      <div class="orb-emitter pointer-events-none">
        <span class="orb-core-pulse" />
        <span class="orb-ripple orb-ripple-1" />
        <span class="orb-ripple orb-ripple-2" />
        <span class="orb-pop orb-pop-1" />
        <span class="orb-pop orb-pop-2" />
        <span class="orb-pop orb-pop-3" />
        <span class="orb-pop orb-pop-4" />
        <span class="orb-pop orb-pop-5" />
        <svg class="orb-star orb-star-1" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>
        <svg class="orb-star orb-star-2" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>
        <svg class="orb-star orb-star-3" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>
      </div>
    </div>

    <!-- Front Half of Physically Curved 3D Cylinder (in front of character) -->
    <canvas
      ref="frontCanvasRef"
      class="orbit-canvas pointer-events-none"
      style="z-index: 60;"
    />
  </div>
</template>

<style scoped>
.hero-orbit-stage {
  cursor: grab;
  touch-action: pan-y;
  isolation: isolate;
  z-index: 0;
}
.hero-orbit-stage:active {
  cursor: grabbing;
}
.orbit-canvas {
  position: absolute;
  top: -28px;
  left: -12px;
  width: calc(100% + 24px);
  height: calc(100% + 40px);
  display: block;
}
@media (min-width: 640px) {
  .orbit-canvas {
    top: -48px;
    left: -40px;
    width: calc(100% + 80px);
    height: calc(100% + 64px);
  }
}
.center-character {
  position: absolute;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  z-index: 45;
  pointer-events: none;
}
.mascot-img {
  width: 184px;
  height: auto;
  display: block;
  object-fit: contain;
  filter: drop-shadow(0 0 18px rgba(139, 92, 246, 0.36)) drop-shadow(0 14px 24px rgba(0, 0, 0, 0.36));
}
@media (min-width: 640px) {
  .mascot-img {
    width: 224px;
  }
}

/* Arcane Magic Circle & Gravity Particles */
@keyframes magicPulse {
  0%, 100% { opacity: 0.65; transform: translate(-50%, -50%) scale(0.96); }
  50% { opacity: 0.95; transform: translate(-50%, -50%) scale(1.06); }
}
.magic-aura {
  animation: magicPulse 3.8s ease-in-out infinite;
}
@keyframes spinOuter {
  from { transform: rotate(0deg); }
  to { transform: rotate(360deg); }
}
@keyframes spinInner {
  from { transform: rotate(360deg); }
  to { transform: rotate(0deg); }
}
.magic-ring-outer {
  animation: spinOuter 28s linear infinite;
  filter: drop-shadow(0 0 8px rgba(168, 85, 247, 0.45));
}
.magic-ring-inner {
  animation: spinInner 18s linear infinite;
}

/* Locked Orb Magic Emitter (positioned directly on the glowing blue-purple orb in his palm) */
.orb-emitter {
  position: absolute;
  left: 89%;
  top: 34.5%;
  width: 0;
  height: 0;
  overflow: visible;
}

@keyframes orbBreathe {
  0%, 100% { transform: translate(-50%, -50%) scale(0.85); opacity: 0.55; }
  50% { transform: translate(-50%, -50%) scale(1.25); opacity: 0.95; }
}
.orb-core-pulse {
  position: absolute;
  width: 34px;
  height: 34px;
  border-radius: 9999px;
  background: radial-gradient(circle, rgba(147, 197, 253, 0.85) 0%, rgba(139, 92, 246, 0.45) 48%, transparent 72%);
  filter: blur(4px);
  animation: orbBreathe 2.4s ease-in-out infinite;
}

@keyframes orbRippleExpand {
  0% { transform: translate(-50%, -50%) scale(0.45); opacity: 0.85; }
  100% { transform: translate(-50%, -50%) scale(2.2); opacity: 0; }
}
.orb-ripple {
  position: absolute;
  width: 28px;
  height: 28px;
  border-radius: 9999px;
  border: 1.5px solid rgba(147, 197, 253, 0.85);
  box-shadow: 0 0 10px rgba(139, 92, 246, 0.7);
  animation: orbRippleExpand 2.6s ease-out infinite;
}
.orb-ripple-2 {
  animation-delay: 1.3s;
  border-color: rgba(192, 132, 252, 0.8);
}

/* Energy bubbles & stars popping directly UP & LEFT from the orb into the 3D product crown */
@keyframes orbPopupArcA {
  0% { transform: translate(-50%, -50%) translate(0, 0) scale(0.2); opacity: 0; }
  18% { transform: translate(-50%, -50%) translate(-6px, -24px) scale(1.15); opacity: 1; }
  65% { transform: translate(-50%, -50%) translate(-38px, -84px) scale(0.9); opacity: 0.85; }
  100% { transform: translate(-50%, -50%) translate(-78px, -126px) scale(0.3); opacity: 0; }
}
@keyframes orbPopupArcB {
  0% { transform: translate(-50%, -50%) translate(0, 0) scale(0.2); opacity: 0; }
  20% { transform: translate(-50%, -50%) translate(6px, -28px) scale(1.1); opacity: 1; }
  65% { transform: translate(-50%, -50%) translate(-18px, -88px) scale(0.85); opacity: 0.8; }
  100% { transform: translate(-50%, -50%) translate(-52px, -132px) scale(0.25); opacity: 0; }
}
@keyframes orbPopupArcC {
  0% { transform: translate(-50%, -50%) translate(0, 0) scale(0.2); opacity: 0; }
  18% { transform: translate(-50%, -50%) translate(-10px, -22px) scale(1.2); opacity: 1; }
  68% { transform: translate(-50%, -50%) translate(-58px, -78px) scale(0.85); opacity: 0.85; }
  100% { transform: translate(-50%, -50%) translate(-106px, -116px) scale(0.25); opacity: 0; }
}

.orb-pop {
  position: absolute;
  border-radius: 9999px;
  background: radial-gradient(circle, #E0F2FE 0%, #60A5FA 45%, #8B5CF6 85%, transparent 100%);
  box-shadow: 0 0 12px rgba(96, 165, 250, 0.95), 0 0 20px rgba(139, 92, 246, 0.65);
}
.orb-pop-1 { width: 9px; height: 9px; animation: orbPopupArcA 2.5s cubic-bezier(0.22, 1, 0.36, 1) infinite; animation-delay: 0s; }
.orb-pop-2 { width: 7px; height: 7px; animation: orbPopupArcB 2.7s cubic-bezier(0.22, 1, 0.36, 1) infinite; animation-delay: 0.55s; }
.orb-pop-3 { width: 10px; height: 10px; animation: orbPopupArcC 2.9s cubic-bezier(0.22, 1, 0.36, 1) infinite; animation-delay: 1.1s; }
.orb-pop-4 { width: 6px; height: 6px; animation: orbPopupArcA 2.4s cubic-bezier(0.22, 1, 0.36, 1) infinite; animation-delay: 1.65s; }
.orb-pop-5 { width: 8px; height: 8px; animation: orbPopupArcB 2.8s cubic-bezier(0.22, 1, 0.36, 1) infinite; animation-delay: 2.15s; }

.orb-star {
  position: absolute;
  color: #BAE6FD;
  filter: drop-shadow(0 0 8px rgba(96, 165, 250, 0.95));
}
.orb-star-1 { width: 13px; height: 13px; animation: orbPopupArcA 2.8s ease-out infinite; animation-delay: 0.3s; }
.orb-star-2 { width: 11px; height: 11px; color: #DDD6FE; animation: orbPopupArcC 3.0s ease-out infinite; animation-delay: 1.35s; }
.orb-star-3 { width: 12px; height: 12px; color: #93C5FD; animation: orbPopupArcB 2.6s ease-out infinite; animation-delay: 2.0s; }
</style>
