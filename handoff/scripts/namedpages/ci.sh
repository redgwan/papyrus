# commit all with message $1
cd /home/user/papyrus/.claude/worktrees/agent-a4207e9badb4809cc
git add -A docs src tests tools resources
git commit -q -m "$1

Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_0125n1858ywHL5mpiMCamkW8" && git log --oneline | head -1
