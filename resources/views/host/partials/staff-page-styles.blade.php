<style>
    .staff-page{ font-family: inherit; max-width: 960px; margin: 0 auto; padding: 20px; color: #23272E; }
    .staff-page h1{ font-size: 1.75rem; font-weight: 700; margin: 0 0 4px; color: #1C3557; }
    .staff-page .subtitle{ color: #5A626E; margin: 0 0 20px; font-size: .95rem; }
    .staff-page .card{ background: #fff; border: 1px solid #E3E2DC; border-radius: 12px; padding: 22px; margin-bottom: 18px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .staff-page .card h2{ font-size: 1.05rem; margin: 0 0 16px; color: #1C3557; }
    .staff-page .grid{ display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
    .staff-page label{ display: block; font-size: .85rem; font-weight: 600; color: #3F4651; margin-bottom: 6px; }
    .staff-page .req{ color: #A3302A; }
    .staff-page .form-control{ width: 100%; padding: 10px 12px; font-size: .95rem; border: 1px solid #CFCDC4; border-radius: 8px; box-sizing: border-box; background: #fff; }
    .staff-page .form-control:focus{ outline: none; border-color: #1C3557; box-shadow: 0 0 0 3px rgba(28, 53, 87,.1); }
    .staff-page .form-control.is-invalid{ border-color: #A3302A; }
    .staff-page .field-error{ color: #8A2722; font-size: .8rem; margin-top: 4px; }
    .staff-page .hint{ color: #5A626E; font-size: .8rem; margin-top: 4px; }
    .staff-page .btn{ display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 8px; border: none; font-weight: 600; font-size: .95rem; cursor: pointer; text-decoration: none; }
    .staff-page .btn-primary{ background: #1C3557; color: #fff; }
    .staff-page .btn-primary:hover{ background: #142844; }
    .staff-page .btn-success{ background: #1C3557; color: #fff; }
    .staff-page .btn-success:hover{ background: #142844; }
    .staff-page .btn-light{ background: #F3F1EA; color: #2C3139; }
    .staff-page .actions{ display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap; margin-top: 18px; }
    .staff-page .alert{ padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: .9rem; line-height: 1.6; }
    .staff-page .alert-error{ background: #FBF0EE; border-left: 4px solid #A3302A; color: #8A2722; }
    .staff-page .alert-error ul{ margin: 6px 0 0; padding-left: 18px; }
    .staff-page .alert-info{ background: #E4EAF2; border-left: 4px solid #1C3557; color: #1C3557; }
    .staff-page .alert-warning{ background: #FBF6EC; border-left: 4px solid #D4BC8A; color: #7A5A12; }
    .staff-page .room-list{ display: grid; gap: 10px; }
    .staff-page .room-option{ display: flex; gap: 12px; align-items: center; border: 1px solid #E3E2DC; border-radius: 10px; padding: 12px 14px; cursor: pointer; margin: 0; font-weight: 400; color: #2C3139; }
    .staff-page .room-option:has(input:checked){ border-color: #1C3557; background: #E4EAF2; }
    .staff-page .room-option .name{ font-weight: 700; color: #1C3557; }
    .staff-page .room-option .price{ margin-left: auto; text-align: right; white-space: nowrap; }
    .staff-page .muted{ color: #5A626E; font-size: .85rem; }
    .staff-page .check{ display: flex; gap: 8px; align-items: center; font-weight: 600; color: #2C3139; }
    .staff-page .summary-row{ display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #E3E2DC; font-size: .95rem; }
    .staff-page .summary-row:last-child{ border-bottom: none; }
    .staff-page .summary-total{ font-size: 1.2rem; font-weight: 800; color: #1C3557; }
</style>
<style>
    .staff-page .tabs{ display: flex; gap: 6px; border-bottom: 1px solid #E3E2DC; margin-bottom: 18px; }
    .staff-page .tabs a{ padding: 10px 14px; text-decoration: none; color: #5A626E; font-weight: 600; border-bottom: 2px solid transparent; margin-bottom: -1px; }
    .staff-page .tabs a.active{ color: #1C3557; border-color: #1C3557; }
    .staff-page .alert-success{ background: #EEF6F0; border-left: 4px solid #1F6B3A; color: #1F6B3A; }
    .staff-page table{ width: 100%; border-collapse: collapse; font-size: .9rem; }
    .staff-page th{ background:#1C3557; color: #fff; text-align: left; padding: 11px 12px; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; white-space: nowrap; }
    .staff-page td{ padding: 11px 12px; border-bottom: 1px solid #F3F1EA; vertical-align: middle; }
    .staff-page tr.highlight td{ background: #EEF6F0; }
    .staff-page .table-wrap{ overflow-x: auto; background: #fff; border: 1px solid #E3E2DC; border-radius: 12px; }
    .staff-page .badge{ display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: .75rem; font-weight: 700; white-space: nowrap; }
    .staff-page .badge-gray{ background: #F3F1EA; color: #3F4651; }
    .staff-page .badge-amber{ background: #FBF0D9; color: #7A5A12; }
    .staff-page .badge-blue{ background: #E4EAF2; color: #142844; }
    .staff-page .badge-green{ background: #E3F1E7; color: #1F6B3A; }
    .staff-page .badge-red{ background: #FBE7E5; color: #8A2722; }
    .staff-page .money{ text-align: right; white-space: nowrap; }
    .staff-page .stats{ display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
    .staff-page .stat{ background: #FBFAF6; border: 1px solid #E3E2DC; border-radius: 10px; padding: 12px 14px; }
    .staff-page .stat span{ display: block; font-size: .8rem; color: #5A626E; margin-bottom: 4px; }
    .staff-page .stat strong{ font-size: 1.15rem; color: #1C3557; }
</style>
