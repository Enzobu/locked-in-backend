#!/bin/bash

# Requires a personal SonarQube token: SONAR_TOKEN=... ./get_sonar_issues.sh
: "${SONAR_TOKEN:?SONAR_TOKEN must be set}"

curl -s -u "${SONAR_TOKEN}:"   "https://sonar.enzo-palermo.com/api/issues/search?componentKeys=Enzobu_GMAO_81882c00-d927-4c30-85f8-a0a5a8983d34&resolved=false&ps=500" | jq '.issues[] | {
    file: .component,
    line: .line,
    severity: .severity,
    type: .type,
    rule: .rule,
    message: .message,
    debt: .effort,
    key: .key
}' > sonar-issues.json
