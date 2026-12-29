"""A synthetic workbook exercises the monthly report through the normal HRMS forms."""
from html import escape
from io import BytesIO
import json
import re
from urllib.error import HTTPError
from urllib.request import Request
from zipfile import ZipFile


def test_book():
    result = BytesIO()
    ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
    rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
    sheets = {
        'Overview': [
            ['January 2031'],
            ['Team', 'Staff', 'Attendance %', 'Productivity %', 'Overall Score %', 'Rating / 5'],
            ['DBA', '2', '.8', '.6', '.7', '3.5'],
            ['All Teams', '2', '.8', '.6', '.7', '3.5'],
        ],
        'DBA': [
            ['Employee', 'Present days', 'Working Days', 'Attendance %', 'Productivity %', 'Overall Score %', 'Rating / 5'],
            ['=Sample <A>', '8', '10', '.8', '.6', '.7', '3.5'],
            ['Second sample', '', '10', '', '.5', '.7', '3.5'],
        ],
        'Management': [
            ['Name', 'Present days', 'Working days', 'Attendance %', 'Team Score %', 'Overall Score %', 'Rating / 5'],
            ['Example lead', '9', '10', '.9', '.7', '.8', '4'],
        ]
    }
    with ZipFile(result, 'w') as z:
        indexes = []
        paths = []
        for i, (name, rows) in enumerate(sheets.items(), 1):
            indexes.append(f'<sheet name="{name}" sheetId="{i}" r:id="rId{i}"/>')
            paths.append(f'<Relationship Id="rId{i}" Target="worksheets/sheet{i}.xml" Type="{rel}/worksheet"/>')
            data = []
            for line, row in enumerate(rows, 1):
                cells = []
                for col, val in zip('ABCDEFG', row):
                    cell = f'{col}{line}'
                    if name == 'DBA' and cell == 'F3':
                        cells.append(f'<c r="{cell}"><f>AVERAGE(D2,E2)</f><v>{val}</v></c>')
                    elif val:
                        cells.append(f'<c r="{cell}" t="inlineStr"><is><t>{escape(val)}</t></is></c>')
                data.append(f'<row r="{line}">{"".join(cells)}</row>')
            z.writestr(f'xl/worksheets/sheet{i}.xml', f'<worksheet xmlns="{ns}"><sheetData>{"".join(data)}</sheetData></worksheet>')
        z.writestr('xl/workbook.xml', f'<workbook xmlns="{ns}" xmlns:r="{rel}"><sheets>{"".join(indexes)}</sheets></workbook>')
        z.writestr('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'+''.join(paths)+'</Relationships>')
    return result.getvalue()


def run_checks(base, get, post, token, admin, employee):
    assert base.startswith('http://127.0.0.1:')
    route = 'super-admin.php?page=pms&month=2031-01'
    _, page = get(admin, route)
    assert 'Preview report' in page and 'Example lead' not in page
    boundary = 'peopleflow-test-boundary'
    body = bytearray()
    for name, value in [('csrf',token(page)), ('action','pms_preview')]:
        body.extend(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
    body.extend(f'--{boundary}\r\nContent-Disposition: form-data; name="report"; filename="sample.xlsx"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode())
    body.extend(test_book())
    body.extend(f'\r\n--{boundary}--\r\n'.encode())
    with admin.open(Request(base+route, data=bytes(body), headers={'Content-Type': 'multipart/form-data; boundary='+boundary})) as response:
        preview = response.read().decode()
    assert 'Preview · January 2031' in preview
    assert 'references row 2 instead of row 3' in preview and 'Attendance unavailable' in preview
    assert 'Example lead' in preview and 'Sample &lt;A&gt;' in preview
    assert preview.count('data-pm-group="staff"') == 2 and preview.count('data-pm-group="management"') == 1
    assert 'Example lead' not in get(admin,route)[1], 'Preview wrote a report'
    def confirmation(html):
        return re.search('name="confirmation" value="([^"]+)"',html).group(1)
    save = {'csrf':token(preview), 'action':'pms_save', 'confirmation':confirmation(preview)}
    _, saved = post(admin, route, save)
    assert 'Saved January 2031' in saved and 'Private draft' in saved
    assert 'Preview expired' in post(admin,route,save)[1]
    _, csv = get(admin,route+'&download=staff')
    assert "'=Sample <A>" in csv and 'Example lead' not in csv
    _, copy = get(admin,route+'&download=copy')
    data = json.loads(copy)
    assert data['tables']['dba']['rows']['3']['F'] == '.7'
    for path in [route, 'employee.php?page=pms',route+'&download=copy',route+'&download=staff']:
        try:
            get(employee,path)
            raise AssertionError('Employee could read a private draft')
        except HTTPError as exc:
            assert exc.code == 403
    params = {'csrf':token(saved), 'action':'pms_preview', 'copy':copy}
    _, revision = post(admin,route,params)
    assert 'name="revise"' in revision
    assert 'Confirm the revision' in post(admin,route,dict(save,confirmation=confirmation(revision)))[1]
    data['tables']['overview']['rows']['3']['B'] = '1'
    assert 'staff count does not match' in post(admin,route,dict(params,copy=json.dumps(data)))[1]
    print('PASS: private PMS draft, cached results, flags, export, role checks and revision guard.')
