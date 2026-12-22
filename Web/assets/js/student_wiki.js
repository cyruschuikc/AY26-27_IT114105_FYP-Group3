(function(){
            var tabs=document.querySelectorAll('.tab'),type=document.getElementById('noteType'),heading=document.getElementById('formHeading'),group=document.getElementById('groupList'),personal=document.getElementById('personalList');
            function clearForm(){
                document.getElementById('noteID').value='';
                document.getElementById('title').value='';
                document.getElementById('content').value='';
                document.getElementById('referenceUrl').value='';
                document.getElementById('category').value=type.value==='personal'?'Memo':'Idea';
                heading.textContent=type.value==='personal'?'New Personal Memo':'New Group Note';
            }
            tabs.forEach(function(t){
                    t.addEventListener('click',function(){
                            tabs.forEach(function(x){
                                x.classList.remove('active')}
                            );
                            t.classList.add('active');
                            type.value=t.dataset.tab;
                            group.classList.toggle('hidden',type.value!=='group');
                            personal.classList.toggle('hidden',type.value!=='personal');
                            clearForm();
                        }
                    );
                }
            );
            document.getElementById('clearBtn').addEventListener('click',clearForm);
            document.querySelectorAll('.edit-btn').forEach(function(b){
                    b.addEventListener('click',function(){
                            var n=JSON.parse(this.dataset.note);
                            type.value=n.note_type;
                            tabs.forEach(function(x){
                                x.classList.toggle('active',x.dataset.tab===type.value)}
                            );
                            group.classList.toggle('hidden',type.value!=='group');
                            personal.classList.toggle('hidden',type.value!=='personal');
                            document.getElementById('noteID').value=n.id;
                            document.getElementById('category').value=n.category;
                            document.getElementById('title').value=n.title;
                            document.getElementById('content').value=n.content;
                            document.getElementById('referenceUrl').value=n.reference_url||'';
                            heading.textContent='Edit Note';
                            window.scrollTo({
                                top:0,behavior:'smooth'}
                            );
                        }
                    );
                }
            );
        }
    )();
