exec(open('docs/backups/before-followup/edit.py',encoding='utf-8').read().split("S='app/Services")[0])
edit('resources/views/admin/aggregator/settlement/index.blade.php','return `Q${data}`;',"return `Q${data}` + (row.follow_up ? ' <span class=\"badge bg-warning text-dark\">Susulan</span>' : '');")
