<style>
.pv{max-width:1392px;margin:0 auto;padding:32px 24px 64px;display:flex;flex-direction:column;gap:28px;color:#16121f;font-size:15px}
.pv h1{margin:0;font-size:40px;line-height:1.14;font-weight:500;letter-spacing:-.035em}
.pv h2{margin:0;font-size:17px;font-weight:600}
.pv-lead{margin:0;color:#5a5566;max-width:680px}
.pv-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px}
.pv-actions{display:flex;flex-wrap:wrap;gap:8px}
.pv-btn{display:inline-flex;align-items:center;height:44px;padding:0 16px;border-radius:12px;border:1px solid #16121f;background:#fff;color:#16121f;font-weight:500;text-decoration:none;font:inherit;cursor:pointer}
.pv-btn.primary{background:#16121f;color:#fff}
.pv-btn.primary:hover{background:#2e2840}.pv-btn:hover{background:#f6f5f9}.pv-btn.primary:hover{color:#fff}
.pv-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px}
.pv-card{border:1px solid #e4e1eb;border-radius:20px;padding:18px 22px;display:flex;flex-direction:column;gap:6px;min-width:0}
.pv-card .k{font-size:14px;color:#6e6879}.pv-card .v{font-size:34px;font-weight:500;letter-spacing:-.03em}.pv-card .s{font-size:13px;color:#6e6879}
.pv-split{display:flex;flex-wrap:wrap;gap:16px}.pv-split>.pv-card{flex:1 1 420px;gap:12px}
.pv-list{display:flex;flex-direction:column;gap:8px;margin:0;padding:0;list-style:none}
.pv-muted{color:#6e6879}.pv-warn{color:#a86a00}.pv-ok{color:#2f7a4c}.pv-bad{color:#b4531f}.pv-blue{color:#1f5bb8}
.pv-chips{display:flex;flex-wrap:wrap;gap:8px}
.pv-chip{display:inline-flex;align-items:center;height:40px;padding:0 14px;border-radius:999px;border:1px solid #e4e1eb;color:#16121f;text-decoration:none;font-size:14px}
.pv-chip.on{background:#16121f;border-color:#16121f;color:#fff}
.pv-pill{display:inline-block;padding:3px 10px;border-radius:999px;font-weight:500;font-size:13px;white-space:nowrap}
.pv-pill.published{background:#e5f3ea;color:#2f7a4c}.pv-pill.listed{background:#e8f0fb;color:#1f5bb8}
.pv-free{font-weight:500}.pv-free.active{color:#2f7a4c}.pv-free.expired,.pv-free.revoked,.pv-free.invalid{color:#a86a00}.pv-free.none,.pv-free.unknown{color:#5a5566;font-weight:400}
.pv-pill.promised{background:#fff6e6;color:#a86a00}.pv-pill.nothing_yet{background:#f7f6fa;color:#5a5566}
.pv-scroll{overflow-x:auto}
.pv-table{width:100%;min-width:1100px;border-collapse:separate;border-spacing:0;border:1px solid #e4e1eb;border-radius:20px;overflow:clip;font-size:14px;line-height:1.45}
.pv-table th,.pv-table td{border-bottom:1px solid #eeecf2;padding:13px 14px;vertical-align:top;text-align:left}
.pv-table thead th{background:#f7f6fa;font-size:12px;font-weight:500;color:#6e6879;letter-spacing:.06em;text-transform:uppercase}
.pv-table tbody tr:last-child th,.pv-table tbody tr:last-child td{border-bottom:0}
.pv-table tbody tr:hover th,.pv-table tbody tr:hover td{background:#f6f5f9}
.pv-table .n{text-align:right;font-variant-numeric:tabular-nums}
.pv-table a{color:#16121f;text-decoration:none}.pv-table a:hover{color:#4a2bc2}
.pv-sub{display:block;font-weight:400;color:#6e6879}
.pv-note{margin:0;font-size:13px;color:#6e6879}
.pv-cols{display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start}
.pv-main{flex:999 1 640px;min-width:0;display:flex;flex-direction:column;gap:24px}
.pv-side{flex:1 1 320px;display:flex;flex-direction:column;gap:16px}
.pv-timeline{border:1px solid #e4e1eb;border-radius:20px;padding:4px 22px}
.pv-entry{display:flex;gap:16px;padding:14px 0;border-bottom:1px solid #eeecf2}.pv-entry:last-child{border-bottom:0}
.pv-entry .d{flex:0 0 76px;font-size:14px;color:#6e6879}
.pv-kv{display:flex;justify-content:space-between;gap:12px}
.pv-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;background:#f4f3f7;padding:8px 10px;border-radius:6px;word-break:break-all}
.pv-form{display:flex;flex-direction:column;gap:12px}
.pv-form label{display:flex;flex-direction:column;gap:6px;font-size:14px;font-weight:500}
.pv-form input,.pv-form select,.pv-form textarea{font:inherit;font-weight:400;border:1px solid #8c8698;border-radius:12px;padding:10px 12px;min-height:44px;background:#fff}
.pv-form textarea{min-height:88px}
.pv-form .row{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}
.pv-alert{border-radius:14px;padding:14px 18px}.pv-alert.ok{background:#e5f3ea;color:#2f7a4c}.pv-alert.err{background:#fbede4;color:#b4531f}
.pv a:focus-visible,.pv button:focus-visible,.pv input:focus-visible,.pv select:focus-visible,.pv textarea:focus-visible{outline:2px solid #673de5;outline-offset:3px}
@media (max-width:640px){.pv h1{font-size:32px}}
</style>
